<?php
/** OpenRouter setup and provider selection for isolated QA generation. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function smg_ai_setup_provider() {
    $provider = get_option( 'smg_ai_active_provider', 'gemini' );
    return 'openrouter' === $provider ? 'openrouter' : 'gemini';
}

function smg_handle_ai_provider_selection() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Permission denied.', 'seo-magico' ) );
    check_admin_referer( 'smg_set_ai_provider' );
    $provider = isset( $_POST['smg_ai_provider'] ) && is_string( $_POST['smg_ai_provider'] ) ? sanitize_key( wp_unslash( $_POST['smg_ai_provider'] ) ) : 'gemini';
    if ( 'openrouter' !== $provider ) {
        $provider = 'gemini';
    }
    update_option( 'smg_ai_active_provider', $provider, false );
    $return_page = isset( $_POST['smg_ai_provider_return'] ) && 'smg-welcome' === sanitize_key( wp_unslash( $_POST['smg_ai_provider_return'] ) ) ? 'smg-welcome' : 'smg-settings';
    wp_safe_redirect( add_query_arg( [ 'page' => $return_page, 'smg_provider_status' => $provider ], admin_url( 'admin.php' ) ) );
    exit;
}
add_action( 'admin_post_smg_set_ai_provider', 'smg_handle_ai_provider_selection' );

function smg_render_ai_setup_selector( $page ) {
    $page = 'smg-welcome' === $page ? 'smg-welcome' : 'smg-settings';
    echo '<div class="smg-provider-switcher-card"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    wp_nonce_field( 'smg_set_ai_provider' );
    echo '<input type="hidden" name="action" value="smg_set_ai_provider"><input type="hidden" name="smg_ai_provider_return" value="' . esc_attr( $page ) . '">';
    echo '<label for="smg-ai-provider"><strong>' . esc_html__( 'AI Provider', 'seo-magico' ) . '</strong></label>';
    echo '<p id="smg-provider-help" class="smg-provider-help">' . esc_html__( 'Choose your AI provider and then select the model you want to use. Providers offer free and paid models with different token and request limits. Usage depends on your own API account.', 'seo-magico' ) . '</p>';
    echo '<select class="smg-provider-select" id="smg-ai-provider" name="smg_ai_provider" aria-describedby="smg-provider-help" onchange="this.form.submit()">';
    foreach ( [ 'gemini' => 'Google Gemini', 'openrouter' => 'OpenRouter' ] as $id => $label ) echo '<option value="' . esc_attr( $id ) . '"' . selected( smg_ai_setup_provider(), $id, false ) . '>' . esc_html( $label ) . '</option>';
    echo '</select><noscript><button class="button" type="submit">' . esc_html__( 'Apply', 'seo-magico' ) . '</button></noscript></form></div>';
}

function smg_or_model_option_label( $id, array $item ) {
    $parts = [ $item['name'] ?? $id ];
    if ( 'openrouter/free' === $id ) {
        $parts[] = __( 'automatic free router', 'seo-magico' );
    } else {
        $parts[] = ! empty( $item['free'] ) ? __( 'free', 'seo-magico' ) : __( 'paid', 'seo-magico' );
    }
    if ( ! empty( $item['vision'] ) ) {
        $parts[] = __( 'vision', 'seo-magico' );
    }
    return sprintf( '%s — %s (%s)', $item['name'] ?? $id, implode( ', ', array_slice( $parts, 1 ) ), $id );
}

function smg_or_render_model_select( $field, $label, $vision = false, $page = 'smg-settings' ) {
    $settings           = (array) get_option( 'smg_or_model_settings', [] );
    $value              = $settings[ $field ] ?? ( 'assistant' === $field ? '' : 'openrouter/free' );
    $selectable_models  = smg_or_models( $vision, false, true );
    $visible_models     = smg_or_models( $vision, false, false );
    $form_attr          = 'smg-settings' === $page ? ' form="smg-settings-form"' : '';
    $field_name         = 'smg-settings' === $page ? 'smg_or_model_settings' : 'smg_or_models';
    echo '<p><label for="smg-or-' . esc_attr( $field ) . '"><strong>' . esc_html( $label ) . '</strong></label><select class="smg-provider-select" id="smg-or-' . esc_attr( $field ) . '" name="' . esc_attr( $field_name ) . '[' . esc_attr( $field ) . ']"' . $form_attr . '>';
    if ( 'assistant' === $field ) echo '<option value=""' . selected( $value, '', false ) . '>' . esc_html__( 'Use default model', 'seo-magico' ) . '</option>';
    if ( smg_or_free_model_id( $value ) && ! isset( $selectable_models[ $value ] ) ) {
        echo '<option value="' . esc_attr( $value ) . '" selected>' . esc_html( $value ) . '</option>';
    }
    foreach ( $selectable_models as $id => $item ) {
        echo '<option value="' . esc_attr( $id ) . '"' . selected( $value, $id, false ) . '>' . esc_html( smg_or_model_option_label( $id, $item ) ) . '</option>';
    }
    echo '</select></p>';
    $free_count = max( 0, count( $selectable_models ) - 1 );
    $paid_count = 0;
    foreach ( $visible_models as $id => $item ) {
        if ( 'openrouter/free' === $id ) {
            continue;
        }
        if ( empty( $item['free'] ) ) {
            $paid_count++;
        }
    }
    echo '<p class="description">' . esc_html( sprintf( __( 'Selectable here: Automatic plus %1$d free OpenRouter models. %2$d paid models are listed below for reference and are not selectable in this build.', 'seo-magico' ), $free_count, $paid_count ) ) . '</p>';
}

function smg_openrouter_preview_messages() {
    return [
        'valid' => __( 'OpenRouter API access verified and key saved securely. No content was generated.', 'seo-magico' ),
        'invalid' => __( 'OpenRouter rejected the key. Check it and try again. Your saved key was not replaced.', 'seo-magico' ),
        'unavailable' => __( 'OpenRouter API access could not be verified. Your saved key was not replaced.', 'seo-magico' ),
        'storage' => __( 'The key could not be saved securely. Your saved key was not replaced.', 'seo-magico' ),
        'removed' => __( 'OpenRouter key removed.', 'seo-magico' ),
        'gemini' => __( 'Google Gemini is selected for AI generation.', 'seo-magico' ),
        'activated' => __( 'Settings saved.', 'seo-magico' ),
        'models' => __( 'Settings saved.', 'seo-magico' ),
        'budget' => __( 'Your key needs a positive limit, for example USD 1. Free models still cost USD 0, but OpenRouter must authorize the key before SEO Magic can use it.', 'seo-magico' ),
    ];
}

function smg_or_render_catalog_reference() {
    $models = smg_or_models( false, false, false );
    if ( empty( $models ) || count( $models ) <= 1 ) {
        return;
    }
    $free = [];
    $paid = [];
    foreach ( $models as $id => $item ) {
        if ( 'openrouter/free' === $id ) {
            continue;
        }
        if ( ! empty( $item['free'] ) ) {
            $free[ $id ] = $item;
        } else {
            $paid[ $id ] = $item;
        }
    }
    echo '<div class="smg-card">';
    echo '<h3>' . esc_html__( 'OpenRouter model catalog', 'seo-magico' ) . '</h3>';
    echo '<p>' . esc_html__( 'SEO Magic can currently generate content with Automatic and free OpenRouter models. Paid models are shown below so you can compare the catalog before a future paid-model release.', 'seo-magico' ) . '</p>';
    echo '<p class="description">' . esc_html( sprintf( __( 'Catalog summary: %1$d free models and %2$d paid models detected.', 'seo-magico' ), count( $free ), count( $paid ) ) ) . '</p>';
    if ( $free ) {
        echo '<details open><summary><strong>' . esc_html__( 'Free models available for selection', 'seo-magico' ) . '</strong></summary><ul>';
        foreach ( $free as $id => $item ) {
            echo '<li><code>' . esc_html( $id ) . '</code> — ' . esc_html( $item['name'] ) . ( ! empty( $item['vision'] ) ? ' <em>(' . esc_html__( 'vision', 'seo-magico' ) . ')</em>' : '' ) . '</li>';
        }
        echo '</ul></details>';
    }
    if ( $paid ) {
        echo '<details><summary><strong>' . esc_html__( 'Paid models shown for reference', 'seo-magico' ) . '</strong></summary><ul>';
        foreach ( $paid as $id => $item ) {
            echo '<li><code>' . esc_html( $id ) . '</code> — ' . esc_html( $item['name'] ) . ( ! empty( $item['vision'] ) ? ' <em>(' . esc_html__( 'vision', 'seo-magico' ) . ')</em>' : '' ) . '</li>';
        }
        echo '</ul></details>';
    }
    echo '</div>';
}

function smg_render_openrouter_preview( $page = 'smg-settings' ) {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $stored = get_option( 'smg_openrouter_preview_key', '' );
    $has_encrypted = is_string( $stored ) && function_exists( 'smg_is_encrypted_secret' ) && smg_is_encrypted_secret( $stored );
    $notice = isset( $_GET['smg_or_status'] ) && is_string( $_GET['smg_or_status'] ) ? sanitize_key( wp_unslash( $_GET['smg_or_status'] ) ) : '';
    $messages = smg_openrouter_preview_messages();
    $key = $has_encrypted && function_exists( 'smg_decrypt_secret' ) ? smg_decrypt_secret( $stored ) : '';
    $has_key = is_string( $key ) && preg_match( '/^sk-or-v1-[A-Za-z0-9_-]{20,180}$/D', $key );
    $mask = $has_key ? smg_get_masked_secret_placeholder( $key ) : 'sk-or-v1-…';
    $qa_ready = class_exists( 'SMG_VNext_Client' ) && SMG_VNext_Client::openrouter_qa_ready();
    echo '<div class="smg-card"><h2>OpenRouter</h2>';
    echo '<p>' . esc_html__( 'Use your own OpenRouter API key. Model usage is billed by OpenRouter, not SEO Magic.', 'seo-magico' ) . '</p>';
    echo '<ol><li><a href="https://openrouter.ai/keys" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Create an OpenRouter API key', 'seo-magico' ) . '</a></li><li>' . esc_html__( 'Name the key SEO Magic. Tags are optional.', 'seo-magico' ) . '</li><li>' . esc_html__( 'Choose an expiration date or no expiration.', 'seo-magico' ) . '</li><li>' . esc_html__( 'Set a positive API key limit, for example USD 1, so OpenRouter can authorize the key. Free models still cost USD 0.', 'seo-magico' ) . '</li><li>' . esc_html__( 'Copy your key and paste it below. Keep it private.', 'seo-magico' ) . '</li></ol>';
    echo '<p>' . esc_html__( 'Free requests share an account-wide daily limit. Changing free models does not reset this limit.', 'seo-magico' ) . '</p>';
    echo '<p class="description">' . esc_html__( 'AI generation sends selected content or images through SEO Magic Workers to OpenRouter and its model providers. Review their privacy policies before enabling generation.', 'seo-magico' ) . '</p>';
    if ( isset( $messages[ $notice ] ) ) {
        $class = in_array( $notice, [ 'valid', 'removed', 'activated', 'models' ], true ) ? 'notice-success' : 'notice-error';
        echo '<div class="notice ' . esc_attr( $class ) . ' inline"><p>' . esc_html( $messages[ $notice ] ) . '</p></div>';
    }
    if ( ! $qa_ready ) {
        echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'OpenRouter generation is not enabled on this installation.', 'seo-magico' ) . '</p></div>';
    }
    echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
    wp_nonce_field( 'smg_openrouter_preview' );
    echo '<input type="hidden" name="action" value="smg_openrouter_preview">';
    echo '<input type="hidden" name="smg_or_return" value="' . esc_attr( 'smg-welcome' === $page ? 'smg-welcome' : 'smg-settings' ) . '">';
    echo '<p><label for="smg-openrouter-preview-key"><strong>' . esc_html__( 'OpenRouter API Key', 'seo-magico' ) . '</strong></label></p>';
    echo '<p><input type="password" id="smg-openrouter-preview-key" class="regular-text" name="smg_openrouter_key" value="" autocomplete="new-password" spellcheck="false" placeholder="' . esc_attr( $mask ) . '"></p>';
    if ( $has_key ) echo '<p class="description">' . esc_html__( 'Key saved; leave blank to test again.', 'seo-magico' ) . '</p>';
    echo '<p class="description">' . esc_html__( 'Testing sends only your API key to OpenRouter to check access. It does not send your content or generate a response.', 'seo-magico' ) . '</p>';
    echo '<p><a href="https://openrouter.ai/collections/free-models/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Free models and limits', 'seo-magico' ) . '</a> · <a href="https://openrouter.ai/models" target="_blank" rel="noopener noreferrer">' . esc_html__( 'All models', 'seo-magico' ) . '</a> · <a href="https://openrouter.ai/activity" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Activity', 'seo-magico' ) . '</a> · <a href="https://openrouter.ai/privacy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy Policy', 'seo-magico' ) . '</a></p>';
    smg_or_render_model_select( 'default', __( 'Default AI Model', 'seo-magico' ), false, $page );
    smg_or_render_model_select( 'assistant', __( 'Content Assistant', 'seo-magico' ), false, $page );
    smg_or_render_model_select( 'image', __( 'Multimedia SEO', 'seo-magico' ), true, $page );
    if ( ! smg_or_catalog() ) echo '<p class="description">' . esc_html__( 'The model list is unavailable. Refresh the models or use the automatic free router.', 'seo-magico' ) . '</p>';
    echo '<p>';
    if ( 'smg-welcome' === $page ) echo '<button type="submit" name="smg_or_action" value="models" class="button button-secondary">' . esc_html__( 'Save Changes', 'seo-magico' ) . '</button> ';
    echo '<button type="submit" name="smg_or_action" value="refresh" class="button button-secondary">' . esc_html__( 'Refresh models', 'seo-magico' ) . '</button></p>';
    echo '<p><button type="submit" name="smg_or_action" value="test" class="button button-primary">' . esc_html__( 'Test and save key', 'seo-magico' ) . '</button> ';
    if ( $has_key ) echo '<button type="submit" name="smg_or_action" value="remove" class="button button-secondary">' . esc_html__( 'Remove OpenRouter key', 'seo-magico' ) . '</button>';
    echo '</p></form></div>';
    smg_or_render_catalog_reference();
}

function smg_openrouter_preview_check_key( $candidate ) {
    if ( ! is_string( $candidate ) || ! preg_match( '/^sk-or-v1-[A-Za-z0-9_-]{20,180}$/D', $candidate ) ) return 'invalid';
    $response = wp_safe_remote_get( 'https://openrouter.ai/api/v1/key', [ 'timeout' => 12, 'redirection' => 0, 'limit_response_size' => 32768, 'headers' => [ 'Authorization' => 'Bearer ' . $candidate, 'Accept' => 'application/json' ] ] );
    if ( is_wp_error( $response ) ) return 'unavailable';
    $status = (int) wp_remote_retrieve_response_code( $response );
    $json = json_decode( wp_remote_retrieve_body( $response ), true );
    if ( in_array( $status, [ 402, 403 ], true ) && 'openrouter_key_limit' === ( $json['error']['metadata']['limit_source'] ?? '' ) ) return 'budget';
    if ( 401 === $status || 403 === $status ) return 'invalid';
    if ( 200 !== $status ) return 'unavailable';
    if ( ! is_array( $json['data'] ?? null ) || ! array_key_exists( 'is_free_tier', $json['data'] ) ) return 'unavailable';
    if ( ! empty( $json['data']['is_management_key'] ) || ! empty( $json['data']['is_provisioning_key'] ) ) return 'invalid';
    if ( isset( $json['data']['limit_remaining'] ) && is_numeric( $json['data']['limit_remaining'] ) && (float) $json['data']['limit_remaining'] <= 0 ) return 'budget';
    return 'valid';
}

function smg_handle_openrouter_preview() {
    if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Permission denied.', 'seo-magico' ) );
    check_admin_referer( 'smg_openrouter_preview' );
    $action = isset( $_POST['smg_or_action'] ) && is_string( $_POST['smg_or_action'] ) ? sanitize_key( wp_unslash( $_POST['smg_or_action'] ) ) : '';
    $result = 'invalid';
    if ( 'refresh' === $action ) {
        smg_or_catalog( true );
        $result = 'models';
    } elseif ( 'models' === $action ) {
        $result = 'models';
    } elseif ( 'remove' === $action ) {
        delete_option( 'smg_openrouter_preview_key' );
        $result = 'removed';
    } elseif ( 'test' === $action ) {
        $candidate = isset( $_POST['smg_openrouter_key'] ) && is_string( $_POST['smg_openrouter_key'] ) ? trim( wp_unslash( $_POST['smg_openrouter_key'] ) ) : '';
        if ( '' === $candidate ) {
            $stored = get_option( 'smg_openrouter_preview_key', '' );
            $candidate = function_exists( 'smg_decrypt_secret' ) ? smg_decrypt_secret( $stored ) : '';
        }
        $result = smg_openrouter_preview_check_key( $candidate );
        if ( 'valid' === $result ) {
            $encrypted = function_exists( 'smg_encrypt_secret' ) ? smg_encrypt_secret( $candidate ) : null;
            if ( ! is_string( $encrypted ) || ! smg_is_encrypted_secret( $encrypted ) ) {
                $result = 'storage';
            } else {
                update_option( 'smg_openrouter_preview_key', $encrypted, false );
                if ( get_option( 'smg_openrouter_preview_key', '' ) !== $encrypted ) {
                    $result = 'storage';
                } else {
                    update_option( 'smg_ai_active_provider', 'openrouter', false );
                }
            }
        }
    }
    if ( in_array( $action, [ 'models', 'test' ], true ) && in_array( $result, [ 'models', 'valid' ], true ) && isset( $_POST['smg_or_models'] ) && is_array( $_POST['smg_or_models'] ) ) {
        $saved = smg_or_sanitize_model_settings( wp_unslash( $_POST['smg_or_models'] ) );
        update_option( 'smg_or_model_settings', $saved, false );
    }
    $return_page = isset( $_POST['smg_or_return'] ) && 'smg-welcome' === sanitize_key( wp_unslash( $_POST['smg_or_return'] ) ) ? 'smg-welcome' : 'smg-settings';
    wp_safe_redirect( add_query_arg( [ 'page' => $return_page, 'smg_or_status' => $result ], admin_url( 'admin.php' ) ) );
    exit;
}
add_action( 'admin_post_smg_openrouter_preview', 'smg_handle_openrouter_preview' );

function smg_render_transport_history() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    $rows = (array) get_option( 'smg_ai_transport_history', [] );
    if ( ! $rows ) return;
    echo '<details class="smg-ai-request-history"><summary><strong>' . esc_html__( 'Recent AI requests', 'seo-magico' ) . '</strong></summary><div style="overflow:auto"><table class="widefat striped"><thead><tr>';
    foreach ( [ __( 'AI Provider', 'seo-magico' ), __( 'Content Assistant', 'seo-magico' ) . ' / API', __( 'AI Model', 'seo-magico' ), 'HTTP / ms', 'Request ID' ] as $heading ) echo '<th>' . esc_html( $heading ) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ( array_slice( $rows, 0, 20 ) as $row ) {
        if ( ! is_array( $row ) ) continue;
        $attempt = '';
        foreach ( (array) ( $row['attempts'] ?? [] ) as $item ) $attempt .= ' | ' . ( $item['model'] ?? '' ) . ': ' . ( $item['http'] ?? '' ) . ' ' . ( $item['classification'] ?? '' );
        echo '<tr><td>' . esc_html( $row['provider'] ?? '' ) . '</td><td>' . esc_html( ( $row['service'] ?? '' ) . '/' . ( $row['operation'] ?? '' ) . ( ! empty( $row['stage'] ) ? ' · ' . $row['stage'] : '' ) ) . '</td><td>' . esc_html( ( $row['requested'] ?? '' ) . ' → ' . ( $row['used'] ?? '' ) ) . '</td><td>' . esc_html( ( $row['http'] ?? '' ) . ' / ' . ( $row['ms'] ?? '' ) . ' · ' . ( $row['code'] ?? '' ) . $attempt ) . '</td><td><code>' . esc_html( $row['request_id'] ?? '' ) . '</code></td></tr>';
    }
    echo '</tbody></table></div></details>';
}
