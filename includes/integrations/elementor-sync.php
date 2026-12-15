<?php
/**
 * Elementor sync helpers for SEO Magic
 * Read static widget text for metadata and protect Elementor content from unsafe writes.
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

if ( ! function_exists( 'smg_elementor_is_builder_page' ) ) {
function smg_elementor_is_builder_page( $post_id ) : bool {
    if ( ! $post_id ) return false;
    // Elementor marks posts with these metas
    $mode = get_post_meta( $post_id, '_elementor_edit_mode', true );
    $data = get_post_meta( $post_id, '_elementor_data', true );
    return ( $mode === 'builder' ) || ! empty( $data );
}}

/** Extract known static text fields only; do not render widgets or execute shortcodes. */
function smg_elementor_metadata_text( $post_id ) : string {
    if ( ! smg_elementor_is_builder_page( $post_id ) ) return '';
    $raw = get_post_meta( $post_id, '_elementor_data', true );
    if ( ! is_string( $raw ) || strlen( $raw ) > 4 * 1024 * 1024 ) return '';
    // WordPress normally returns unslashed JSON. Do not unslash valid JSON twice.
    $nodes = json_decode( $raw, true, 128 );
    if ( ! is_array( $nodes ) ) $nodes = json_decode( wp_unslash( $raw ), true, 128 );
    if ( ! is_array( $nodes ) ) return '';
    $fields = [ 'heading' => ['title'], 'text-editor' => ['editor'], 'button' => ['text'], 'icon-box' => ['title_text','description_text'], 'image-box' => ['title_text','description_text'], 'alert' => ['alert_title','alert_description'], 'testimonial' => ['testimonial_content','testimonial_name','testimonial_job'] ];
    $parts = []; $bytes = 0; $count = 0;
    $walk = static function ( array $elements, $depth = 0 ) use ( &$walk, &$parts, &$bytes, &$count, $fields ) {
        if ( $depth > 40 ) return;
        foreach ( $elements as $node ) {
            if ( ++$count > 5000 || $bytes >= 24000 ) return;
            if ( ! is_array( $node ) ) continue;
            $settings = $node['settings'] ?? [];
            $type = $node['widgetType'] ?? '';
            if ( 'widget' === ( $node['elType'] ?? '' ) && is_string( $type ) && isset( $fields[$type] ) && is_array( $settings ) ) {
                foreach ( $fields[$type] as $field ) {
                    if ( ! empty( $settings['__dynamic__'][$field] ) || ! isset( $settings[$field] ) || ! is_string( $settings[$field] ) ) continue;
                    $text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( $settings[$field] ), true ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ?? '' );
                    if ( '' === $text || isset( $parts[$text] ) ) continue;
                    $remaining = 24000 - $bytes;
                    if ( strlen( $text ) > $remaining ) {
                        if ( ! function_exists( 'mb_strcut' ) ) continue;
                        $text = mb_strcut( $text, 0, $remaining, 'UTF-8' );
                    }
                    $parts[$text] = true; $bytes += strlen( $text ) + 1;
                    if ( $bytes >= 24000 ) break;
                }
            }
            if ( isset( $node['elements'] ) && is_array( $node['elements'] ) ) $walk( $node['elements'], $depth + 1 );
        }
    };
    $walk( $nodes );
    return implode( "\n", array_keys( $parts ) );
}

/** Until widget-by-widget editing is validated, never replace an Elementor layout. */
function smg_elementor_content_error() {
    return new WP_Error( 'elementor_content_protected', __( 'This page uses Elementor. Generate SEO metadata here and edit its content in Elementor to preserve the design.', 'seo-magico' ), [ 'status' => 422, 'retryable' => false ] );
}
// Compatibility helpers are intentionally read-only. No widget or post is written.
function smg_elementor_update_first_text_widget( int $post_id, string $html ) : bool { return false; }
function smg_elementor_sync_content( int $post_id, string $html ) : bool { return false; }

/** Fail closed: only explicitly supported static text nodes are editable. */
function smg_elementor_edit_error( $code = 'elementor_map_changed' ) {
    $messages = [
        'elementor_map_changed' => __( 'The Elementor page or its text map changed. Reload the page in Content Assistant before continuing.', 'seo-magico' ),
        'elementor_no_editable_text' => __( 'This Elementor page has no supported static text to optimize. You can still edit its SEO metadata.', 'seo-magico' ),
        'elementor_invalid_text' => __( 'The proposal changed a protected Elementor text segment. No content was saved.', 'seo-magico' ),
        'elementor_write_failed' => __( 'WordPress could not confirm the Elementor text update. Reload the page before trying again.', 'seo-magico' ),
    ];
    return new WP_Error( $code, $messages[$code] ?? $messages['elementor_map_changed'], [ 'status' => 'elementor_no_editable_text' === $code ? 422 : 409, 'retryable' => false ] );
}

/** Split only ordinary static HTML; preserve every original byte outside editable text nodes. */
function smg_elementor_text_parts( $html ) {
    if ( ! is_string($html) || strlen($html)>48000 || preg_match('~\[|\]|\{\{|\}\}|%%SMG_|<\?|<!--~i',$html) ) return [];
    $parts = wp_html_split($html);
    if ( implode('', $parts) !== $html ) return [];
    $stack=[]; $block_stack=[]; $editable=[]; $groups=[]; $linked_groups=[];
    // Text leaves on either side of an inline link are not independent sentences.
    // Keep their nearest enclosing flow block intact, including whitespace and punctuation.
    // Other blocks in the same widget remain editable.
    $flow_tags=['p','div','h1','h2','h3','h4','h5','h6','li','blockquote','section','article','header','footer','main','aside','nav','address','figure','figcaption','ul','ol'];
    $allowed=['p','div','span','h1','h2','h3','h4','h5','h6','ul','ol','li','b','strong','i','em','u','s','small','sub','sup','a','br','img','hr','section','article','header','footer','main','aside','nav','address','blockquote','figure','figcaption','mark','del','ins','font','wbr'];
    foreach($parts as $index=>$part) {
        if (''===$part) continue;
        if ('<'===$part[0]) {
            if (preg_match('~^</([a-z][a-z0-9]*)\s*>$~iD',$part,$m)) {
                if (array_pop($stack)!==strtolower($m[1])) return [];
                array_pop($block_stack);
            } elseif (preg_match('~^<([a-z][a-z0-9]*)(?:\s[^<>]*|/?)>$~iD',$part,$m)) {
                $tag=strtolower($m[1]);
                if (!in_array($tag,$allowed,true)) return [];
                $group=$block_stack ? end($block_stack) : -1;
                if ('a'===$tag) $linked_groups[$group]=true;
                if (!in_array($tag,['br','img','hr','wbr'],true)) {
                    $stack[]=$tag;
                    $block_stack[]=in_array($tag,$flow_tags,true)?$index:$group;
                }
            } else return [];
            continue;
        }
        // Anchors (including their labels) are never sent or rewritten. Skip raw URLs, shortcodes and template tokens.
        $text=html_entity_decode($part, ENT_QUOTES|ENT_HTML5,'UTF-8');
        if (in_array('a',$stack,true) || preg_match('~[<>\[\]{}]|https?://|www\.|[\w.+-]+@[\w.-]+\.|%%SMG_|\b(?:do\s+not|don[’\']t|never|must\s+not|should\s+not)\b~iu',$text) || !preg_match('/\p{L}/u',$text)) continue;
        if (!preg_match('/^(\s*)(.*?)(\s*)$/usD',$text,$m) || ''===trim($m[2])) continue;
        $editable[$index]=['text'=>$m[2], 'prefix'=>$m[1], 'suffix'=>$m[3]];
        $groups[$index]=$block_stack ? end($block_stack) : -1;
    }
    foreach($groups as $index=>$group) if (isset($linked_groups[$group])) unset($editable[$index]);
    return $stack ? [] : ['parts'=>$parts,'editable'=>$editable];
}

/** The editor receives only text and opaque IDs. Widget settings never leave the server. */
function smg_elementor_decode_tree( $raw ) {
    if (!is_string($raw) || strlen($raw)>4*1024*1024) return null;
    $nodes=json_decode($raw,false,128);
    if (is_string($nodes)) $nodes=json_decode($nodes,false,128);
    return is_array($nodes)?$nodes:null;
}

function smg_elementor_assistant_state( $post_id, $raw = null ) {
    if (null===$raw) $raw=get_post_meta($post_id,'_elementor_data',true);
    $empty=['content'=>'','block_map'=>['version'=>3,'kind'=>'elementor','post_id'=>(int)$post_id,'source_hash'=>hash('sha256',is_string($raw)?$raw:''),'editable'=>[]]];
    if (!is_string($raw) || strlen($raw)>4*1024*1024) return $empty;
    // Decode objects as objects: empty settings {}, arrays [] and numeric keys retain their JSON type.
    $nodes=smg_elementor_decode_tree($raw);
    if (!is_array($nodes)) return $empty;
    $entries=[]; $seen=[]; $count=0; $bytes=0; $invalid=false; $full=false;
    $walk=static function($elements,$path=[],$depth=0) use (&$walk,&$entries,&$seen,&$count,&$bytes,&$invalid,&$full,$empty) {
        if ($depth>40) { $invalid=true; return; }
        foreach($elements as $i=>$node) {
            if (++$count>5000 || !is_object($node) || !isset($node->id) || !is_string($node->id) || ''===$node->id || isset($seen[$node->id])) { $invalid=true; return; }
            $seen[$node->id]=true; $p=array_merge($path,[$i]);
            $type=$node->widgetType??''; $settings=$node->settings??null;
            $fields=['heading'=>['title'],'text-editor'=>['editor'],'icon-box'=>['title_text','description_text'],'image-box'=>['title_text','description_text'],'alert'=>['alert_title','alert_description']];
            if (!$full && 'widget'===($node->elType??'') && is_object($settings)) foreach (($fields[$type]??[]) as $field) {
                if (!empty($settings->__dynamic__->$field) || !empty($settings->__globals__->$field) || !isset($settings->$field) || !is_string($settings->$field)) continue;
                $split=smg_elementor_text_parts($settings->$field);
                foreach(($split['editable']??[]) as $part=>$data) {
                    if (count($entries)>=80 || $bytes+strlen($data['text'])>24000) { $full=true; break 2; }
                    $bytes+=strlen($data['text']);
                    $id='smg-el-'.substr(hash('sha256',$empty['block_map']['source_hash'].'|'.$node->id.'|'.$field.'|'.$part),0,24);
                    $entries[$id]=['path'=>$p,'widget_id'=>$node->id,'field'=>$field,'part'=>$part,'text'=>$data['text']];
                }
            }
            if (isset($node->elements) && is_array($node->elements)) $walk($node->elements,$p,$depth+1);
            if ($invalid) return;
        }
    };
    $walk($nodes);
    if ($invalid || !$entries) return $empty;
    $map=$empty['block_map']; $html='';
    foreach($entries as $id=>$entry) {
        $html.='<p id="'.$id.'">'.htmlspecialchars($entry['text'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')."</p>\n";
        unset($entry['text']); $map['editable'][$id]=$entry;
    }
    return ['content'=>trim($html),'block_map'=>$map];
}

/** Validate ID set, order and plain text. Return a virtual Gutenberg document solely for the existing AI contract. */
function smg_elementor_projection_values( $content, array $map, $identified = true ) {
    $pattern=$identified?'~<p\s+id=[\"\'](smg-el-[a-f0-9]{24})[\"\']\s*>([^<]*)</p\s*>~i':'~<p\s*>([^<]*)</p\s*>~i';
    if (!preg_match_all($pattern,(string)$content,$matches,PREG_SET_ORDER) || trim(preg_replace($pattern,'',(string)$content))!=='') return smg_elementor_edit_error('elementor_invalid_text');
    $ids=array_keys($map['editable']??[]);
    if (count($ids)!==count($matches)) return smg_elementor_edit_error('elementor_invalid_text');
    $values=[];
    foreach($matches as $i=>$m) {
        if ($identified && $m[1]!==$ids[$i]) return smg_elementor_edit_error('elementor_invalid_text');
        $text=trim(html_entity_decode($m[$identified?2:1],ENT_QUOTES|ENT_HTML5,'UTF-8'));
        if (''===$text || strlen($text)>12000 || preg_match('~[<>\[\]{}]|https?://|www\.|[\w.+-]+@[\w.-]+\.|%%SMG_|SMG_INLINE_LINK_|[\x00-\x08\x0B\x0C\x0E-\x1F]~iu',$text)) return smg_elementor_edit_error('elementor_invalid_text');
        $values[$ids[$i]]=$text;
    }
    return $values;
}

function smg_elementor_validate_projection($post_id,$content,$received_map) {
    $state=smg_elementor_assistant_state($post_id);
    $map=$state['block_map'];
    if (!is_array($received_map) || wp_json_encode($map)!==wp_json_encode($received_map)) return smg_elementor_edit_error();
    if (!$map['editable']) return smg_elementor_edit_error('elementor_no_editable_text');
    $values=smg_elementor_projection_values($content,$map);
    if (is_wp_error($values)) return $values;
    $virtual='';
    foreach($values as $value) $virtual.='<!-- wp:paragraph --><p>'.htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')."</p><!-- /wp:paragraph -->\n";
    return ['virtual'=>$virtual,'map'=>$map,'values'=>$values];
}

function smg_elementor_identify_proposal($content,array $map) {
    $values=smg_elementor_projection_values($content,$map,false);
    if (is_wp_error($values)) return $values;
    $out='';
    foreach($values as $id=>$text) $out.='<p id="'.$id.'">'.htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')."</p>\n";
    return trim($out);
}

/** Merge into the original object tree by widget ID, path, field and original text-node index. */
function smg_elementor_merge_text($post_id,$content,$received_map,$raw) {
    $state=smg_elementor_assistant_state($post_id,$raw); $map=$state['block_map'];
    if (!is_array($received_map) || wp_json_encode($map)!==wp_json_encode($received_map)) return smg_elementor_edit_error();
    if (!$map['editable']) return ''===trim($content)?$raw:smg_elementor_edit_error('elementor_no_editable_text');
    $values=smg_elementor_projection_values($content,$map);
    if (is_wp_error($values)) return $values;
    $nodes=smg_elementor_decode_tree($raw); $groups=[];
    foreach($map['editable'] as $id=>$entry) $groups[$entry['widget_id'].'|'.$entry['field']][$id]=$entry;
    $changed=false;
    foreach($groups as $widget=>$entries) {
        $first=reset($entries); $list=$nodes; $node=null;
        foreach($first['path'] as $index) { $node=$list[$index]??null; if (!is_object($node)) return smg_elementor_edit_error(); $list=$node->elements??[]; }
        $field=$first['field'];
        if (!$node || $node->id!==$first['widget_id'] || !isset($node->settings->$field)) return smg_elementor_edit_error();
        $split=smg_elementor_text_parts($node->settings->$field);
        foreach($entries as $id=>$entry) {
            $part=$entry['part']; $original=$split['editable'][$part]??null;
            if (!$original) return smg_elementor_edit_error();
            if ($original['text']===$values[$id]) continue;
            $split['parts'][$part]=htmlspecialchars($original['prefix'].$values[$id].$original['suffix'],ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); $changed=true;
        }
        $node->settings->$field=implode('',$split['parts']);
    }
    if (!$changed) return $raw;
    $json=wp_json_encode($nodes,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRESERVE_ZERO_FRACTION);
    if (is_string($json) && is_string(json_decode($raw,false,128))) $json=wp_json_encode($json,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    return is_string($json)?$json:smg_elementor_edit_error('elementor_write_failed');
}

function smg_elementor_save_text($post_id,$content,$map) {
    wp_cache_delete($post_id,'post_meta');
    $raw=get_post_meta($post_id,'_elementor_data',true);
    $next=smg_elementor_merge_text($post_id,$content,$map,$raw);
    if (is_wp_error($next)) return $next;
    if ($next===$raw) return true;
    // Compare-and-swap prevents an intervening Elementor edit from being overwritten.
    if (!update_post_meta($post_id,'_elementor_data',wp_slash($next),$raw) || get_post_meta($post_id,'_elementor_data',true)!==$next) return smg_elementor_edit_error('elementor_write_failed');
    delete_post_meta($post_id,'_elementor_element_cache');
    clean_post_cache($post_id);
    if (class_exists('\\Elementor\\Core\\Files\\CSS\\Post')) {
        try { $css=new \Elementor\Core\Files\CSS\Post($post_id); $css->delete(); } catch (\Throwable $e) { /* The saved data is authoritative. */ }
    }
    return true;
}
