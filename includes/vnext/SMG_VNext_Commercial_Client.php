<?php
/** Commercial service connection. Release packages need no operator constants. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class SMG_VNext_Commercial_Client {
    const BASE = 'https://smg-vnext-registry-qa.seo-magico-click.workers.dev/commercial/v1';
    const OPTION = 'smg_vnext_commercial_installation_v1';
    const LOCK = 'smg_vnext_commercial_lock_v1';
    const DISCONNECTED = 'smg_vnext_commercial_disconnected';
    const SERVICES = [ 'metadata', 'media', 'assistant', 'audit', 'linking', 'schema', 'woo' ];
    public static function origin() {
        $p = wp_parse_url( home_url( '/' ) );
        if ( ! is_array( $p ) || 'https' !== ( $p['scheme'] ?? '' ) || isset( $p['port'] ) || isset( $p['user'] ) || isset( $p['pass'] ) || isset( $p['query'] ) || isset( $p['fragment'] ) || '/' !== ( $p['path'] ?? '/' ) ) return '';
        $host = strtolower( (string) ( $p['host'] ?? '' ) );
        if ( strlen( $host ) > 245 || ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $host ) || filter_var( $host, FILTER_VALIDATE_IP ) || preg_match( '/\.(?:local|localhost)$/D', $host ) || 'lofty-bisque-sparrow-52.hostingersite.com' === $host ) return '';
        return 'https://' . $host;
    }
    public static function configured() {
        return defined('SMG_VNEXT_PACKAGE') && SMG_VNEXT_PACKAGE===true && (defined('SMG_VNEXT_COMMERCIAL_ENABLED') ? SMG_VNEXT_COMMERCIAL_ENABLED===true : (defined('SMG_VNEXT_RELEASE_PACKAGE') && SMG_VNEXT_RELEASE_PACKAGE===true))
            && !defined('SMG_VNEXT_QA_REGISTRY_ACCESS_SECRET') && !defined('SMG_VNEXT_QA_SYNTHETIC_LICENSE_KEY')
            && (!defined('SMG_VNEXT_QA_ENABLED')||SMG_VNEXT_QA_ENABLED!==true) && (!defined('SMG_VNEXT_QA_REGISTRY_ENABLED')||SMG_VNEXT_QA_REGISTRY_ENABLED!==true)
            && (!defined('SMG_VNEXT_PREVIEW_ENABLED')||SMG_VNEXT_PREVIEW_ENABLED!==true) && !is_multisite() && ''!==self::origin() && ''!==self::key();
    }
    private static function key() {
        if ( ! function_exists( 'wp_salt' ) || ! function_exists( 'openssl_encrypt' ) || ! function_exists( 'openssl_decrypt' ) ) return '';
        $material = wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' );
        return strlen( $material ) >= 64 ? hash_hmac( 'sha256', self::OPTION, $material, true ) : '';
    }
    private static function read() {
        $record = get_option( self::OPTION, null );
        if ( null === $record ) return [];
        $key = self::key();
        if ( ! $key || ! is_array( $record ) || ! is_string( $record['sealed'] ?? null ) ) return null;
        $raw = base64_decode( $record['sealed'], true );
        if ( ! is_string( $raw ) || strlen( $raw ) < 29 || strlen( $raw ) > 65536 ) return null;
        $plain = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ), self::OPTION );
        $state = is_string( $plain ) ? json_decode( $plain, true ) : null;
        return is_array( $state ) && self::origin() === ( $state['origin'] ?? '' ) && self::BASE === ( $state['endpoint'] ?? '' ) && preg_match( '/^c-[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', (string) ( $state['id'] ?? '' ) ) ? $state : null;
    }
    private static function save( array $state, array $lock ) {
        if ( $lock !== smg_ai_read_option_direct( self::LOCK ) || $lock['expires_at'] <= time() ) return false;
        $key = self::key(); if ( ! $key ) return false;
        $iv = random_bytes( 12 ); $tag = '';
        $raw = wp_json_encode( $state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
        $sealed = is_string( $raw ) ? openssl_encrypt( $raw, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, self::OPTION ) : false;
        if ( ! is_string( $sealed ) || 16 !== strlen( $tag ) ) return false;
        $record = [ 'sealed' => base64_encode( $iv . $tag . $sealed ) ];
        return null === get_option( self::OPTION, null ) ? add_option( self::OPTION, $record, '', false ) : update_option( self::OPTION, $record, false );
    }
    private static function lock() {
        if ( ! function_exists( 'smg_ai_claim_option_lock' ) || ! function_exists( 'smg_ai_read_option_direct' ) || ! function_exists( 'smg_ai_release_lock_record' ) ) return null;
        $lock = [ 'option' => self::LOCK, 'token' => wp_generate_uuid4(), 'expires_at' => time() + 90 ];
        if ( ! smg_ai_claim_option_lock( self::LOCK, $lock ) ) return null;
        wp_cache_delete( self::OPTION, 'options' );
        return $lock;
    }
    private static function error( $code, $status = 503, $retry = false, array $diagnostic = [] ) {
        return new WP_Error( $code, __( 'SEO Magic could not establish the service connection. No content was changed.', 'seo-magico' ), [ 'status' => $status, 'retryable' => $retry ] + $diagnostic );
    }
    private static function hashes( array $state ) {
        $hashes = [];
        foreach ( self::SERVICES as $service ) {
            $secret = $state['services'][ $service ]['secret'] ?? '';
            if ( ! is_string( $secret ) || ! preg_match( '/^[a-f0-9]{64}$/D', $secret ) ) return [];
            $hashes[ $service ] = hash( 'sha256', $secret );
        }
        return $hashes;
    }
    private static function payload( array $state ) {
        return [ 'installation_id' => $state['id'], 'site_origin' => $state['origin'], 'refresh_hashes' => self::hashes( $state ) ];
    }
    private static function fingerprint( array $state ) {
        return hash( 'sha256', wp_json_encode( self::payload( $state ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
    }
    /** Do not expose response text, credentials, headers or unknown upstream fields. */
    private static function remote_error($status,$data,$request_id) {
        $allowed=['commercial_disabled','not_found','commercial_access_denied','commercial_restricted','commercial_ip_unavailable','commercial_rate_limited','registration_invalid','commercial_mutations_disabled','site_proof_required','site_proof_failed','commercial_evidence_unavailable','pro_entitlement_unverified','commercial_batch_incomplete','commercial_release_pending','registry_not_configured','registry_state_rejected','registry_state_unavailable','installation_revoked','installation_unauthorized','registration_conflict','registration_rate_limited','refresh_rate_limited','unauthorized','invalid_request','invalid_json','json_required','request_too_large'];
        $detail=['request_id'=>$request_id,'registry_http_status'=>$status];
        $code=$status===429?'commercial_rate_limited':'commercial_connection_rejected';
        if(is_array($data)&&($data['success']??null)===false&&($data['request_id']??null)===$request_id&&$status>=400&&$status<=599){
            $remote=$data['error_code']??null;
            if(in_array($remote,$allowed,true)){$code=$remote;$detail['registry_error_code']=$remote;}
            $d=$data['commercial_diagnostic']??null;
            if(is_array($d)&&($d['stage']??null)==='issuer'&&in_array($code,['commercial_evidence_unavailable','site_proof_failed','commercial_release_pending'],true)&&in_array($d['reason']??null,['issuer_unauthorized','invalid_request','issuer_disabled','commercial_restricted','site_proof_failed','commercial_release_unavailable','commercial_evidence_unavailable','issuer_unavailable','issuer_timeout','issuer_invalid_response','issuer_http_rejected','issuer_transport_failed'],true)){
                $safe=['stage'=>'issuer','reason'=>$d['reason'],'http_status'=>null];
                if(is_int($d['http_status']??null)&&$d['http_status']>=100&&$d['http_status']<=599)$safe['http_status']=$d['http_status'];
                if($d['reason']==='site_proof_failed'&&in_array($d['proof_reason']??null,['proof_invalid','proof_dns_empty','proof_dns_rejected','proof_transport_failed','proof_http_rejected','proof_response_invalid','proof_digest_mismatch','proof_response_too_large'],true)){
                    $safe['proof_reason']=$d['proof_reason'];
                    if($d['proof_reason']==='proof_http_rejected'&&is_int($d['proof_http_status']??null)&&$d['proof_http_status']>=100&&$d['proof_http_status']<=599)$safe['proof_http_status']=$d['proof_http_status'];
                }
                $detail['commercial_diagnostic']=$safe;
            }
        }
        return self::error($code,$status>=400&&$status<=599?$status:502,$status===429||$status>=500,$detail);
    }
    private static function call($action,array $payload) {
        if(!self::configured()||!in_array($action,['register','renew','revoke','release'],true))return self::error('commercial_disabled');
        $request_id=wp_generate_uuid4();
        $response=wp_safe_remote_post(self::BASE.'/install/'.$action,[
            'body'=>wp_json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE),
            'headers'=>['Content-Type'=>'application/json','Accept'=>'application/json','X-SMG-Site-Origin'=>self::origin(),'X-SMG-Request-Id'=>$request_id],
            'timeout'=>($action==='register'&&($payload['proof']['intent']??'')==='activate')?30:18,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>32769,'blocking'=>true,
        ]);
        if(is_wp_error($response))return self::error('commercial_transport',503,true,['request_id'=>$request_id]);
        $status=(int)wp_remote_retrieve_response_code($response);$raw=(string)wp_remote_retrieve_body($response);
        $data=strlen($raw)<=32768?json_decode($raw,true):null;
        if($status!==200||!is_array($data)||true!==($data['success']??false))return self::remote_error($status,$data,$request_id);
        return $data;
    }
    private static function license() {
        if(!defined('SMG_PRO_VNEXT_PACKAGE')||SMG_PRO_VNEXT_PACKAGE!==true)return '';
        $v=get_option('smg_license_key','');return is_string($v)?trim($v):'';
    }
    private static function binding($license) {return $license===''?'':hash_hmac('sha256',$license,self::key());}
    private static function license_valid_format($license) {return is_string($license)&&($license===''||(strlen($license)>=12&&strlen($license)<=512&&!preg_match('/[\x00-\x20\x7f]/',$license)));}
    private static function token_item($item,$secret,$started,$tier) {
        if(!is_array($item)||true!==($item['success']??false)||$tier!==($item['tier']??'')||!is_string($item['access_token']??null)||!preg_match('/^[A-Za-z0-9._-]{40,4096}$/D',$item['access_token'])||!is_int($item['expires_in']??null)||$item['expires_in']<5||$item['expires_in']>900||$started+$item['expires_in']<=time()+30||!is_int($item['refresh_expires_at']??null)||$item['refresh_expires_at']<=time()||$item['refresh_expires_at']>$started+366*86400)return null;
        return ['secret'=>$secret,'token'=>$item['access_token'],'expires_at'=>$started+$item['expires_in'],'refresh_expires_at'=>$item['refresh_expires_at'],'tier'=>$tier];
    }
    private static function valid_state($state) {return is_array($state)&&count(self::hashes($state))===count(self::SERVICES)&&hash_equals(self::fingerprint($state),(string)($state['fingerprint']??''));}
    public static function connected() {return self::configured()&&self::valid_state($state=self::read())&&'active'===($state['status']??'');}
    private static function fresh($state,$license,$margin=30) {
        if(!self::valid_state($state)||'active'!==($state['status']??'')||!hash_equals(self::binding($license),(string)($state['license_binding']??'')))return false;
        $tier=$license===''?'free':'pro';
        foreach(self::SERVICES as $service){$item=$state['services'][$service]??[];if($tier!==($item['tier']??'')||!is_string($item['token']??null)||!preg_match('/^[A-Za-z0-9._-]{40,4096}$/D',$item['token'])||($item['expires_at']??0)<=time()+$margin||($item['refresh_expires_at']??0)<=time())return false;}
        return true;
    }
    public static function has_pro() {return self::configured()&&($license=self::license())!==''&&self::fresh(self::read(),$license);}
    private static function prepare_proof($state,$license,$intent=null) {
        $id=bin2hex(random_bytes(16));$secret=bin2hex(random_bytes(32));
        $parts=['smg-commercial-site-proof-v1',$state['origin'],$state['id'],$state['fingerprint'],$id,$secret];
        if($intent!==null){$parts[]=$intent;$parts[]=hash('sha256',$license);}
        $digest=hash('sha256',implode("\n",$parts));
        if(!set_transient('smg_commercial_proof_'.$id,$digest,180))return null;
        $proof=['challenge_id'=>$id,'challenge_secret'=>$secret];if($license!=='')$proof['license_key']=$license;if($intent!==null)$proof['intent']=$intent;
        return $proof;
    }
    public static function proof_route() {
        if(!self::configured())return;
        register_rest_route('smg-vnext/v1','/site-proof/(?P<id>[a-f0-9]{32})',['methods'=>'GET','permission_callback'=>'__return_true','callback'=>static function($r){
            $id=$r->get_url_params()['id']??null;$digest=is_string($id)&&preg_match('/^[a-f0-9]{32}$/D',$id)?get_transient('smg_commercial_proof_'.$id):false;
            $valid=is_string($digest)&&preg_match('/^[a-f0-9]{64}$/D',$digest);
            return new WP_REST_Response($valid?['challenge_id'=>$id,'digest'=>$digest]:['error'=>'not_found'],$valid?200:404,['Cache-Control'=>'no-store, private','X-Robots-Tag'=>'noindex, nofollow']);
        }]);
    }
    /** Explicit activation only on the administrator form; automatic connect/renew remain read-only. */
    public static function connect($candidate=null,$activate=false,$manual=false) {
        if(!self::configured()||!current_user_can('manage_options'))return self::error('commercial_forbidden',403);
        if($candidate!==null&&(!defined('SMG_PRO_VNEXT_PACKAGE')||SMG_PRO_VNEXT_PACKAGE!==true))return self::error('commercial_forbidden',403);
        $license=$candidate===null?self::license():$candidate;
        if($activate===true&&($candidate===null||$license===''))return self::error('commercial_license_format',400);
        if(!self::license_valid_format($license))return self::error('commercial_license_format',400);
        $lock=self::lock();if(!$lock)return self::error('commercial_busy',409);
        $proof=null;
        try{
            $state=self::read();if($state===null)return self::error('commercial_state_unreadable',409);
            if($license===''&&!empty($state['license_binding'])&&defined('SMG_PRO_VNEXT_PACKAGE')&&SMG_PRO_VNEXT_PACKAGE===true)return self::error('commercial_license_unavailable',403); // Deactivating the add-on permits a Free downgrade without releasing a purchased seat.
            if($activate===true&&!empty($state['license_binding'])&&!hash_equals($state['license_binding'],self::binding($license)))return self::error('commercial_release_first',409);
            if(self::fresh($state,$license,90)){delete_option(self::DISCONNECTED);return $activate===true?self::persist_license($license):true;}
            if(!$state){$state=['id'=>'c-'.wp_generate_uuid4(),'origin'=>self::origin(),'endpoint'=>self::BASE,'status'=>'pending','services'=>[]];foreach(self::SERVICES as $service)$state['services'][$service]=['secret'=>bin2hex(random_bytes(32))];$state['fingerprint']=self::fingerprint($state);}
            if(!self::valid_state($state)||!in_array($state['status']??'',['pending','active'],true))return self::error('commercial_state_invalid',409);
            if($manual!==true&&($state['retry_after']??0)>time())return self::pending_error($state);
            $action=$state['status']==='active'?'renew':'register';
            $state['retry_after']=time()+60;if(!self::save($state,$lock))return self::error('commercial_state_persist_failed');
            $payload=array_merge(self::payload($state),['registration_fingerprint'=>$state['fingerprint']]);
            if($action==='register'||$license!==''){$proof=self::prepare_proof($state,$license,$activate===true?'activate':null);if(!$proof)return self::remember_error($state,$lock,self::error('commercial_proof_unavailable'));$payload['proof']=$proof;}
            $started=time();$data=self::call($action,$payload);if(is_wp_error($data))return self::remember_error($state,$lock,$data);
            $tier=$license===''?'free':'pro';
            if('active'!==($data['status']??'')||$tier!==($data['tier']??'')||$state['id']!==($data['installation_id']??'')||$state['origin']!==($data['site_origin']??'')||$state['fingerprint']!==($data['registration_fingerprint']??'')||!is_array($data['services']??null)||count($data['services'])!==count(self::SERVICES))return self::remember_error($state,$lock,self::error('commercial_batch_incomplete',502));
            $next=[];foreach(self::SERVICES as $service){$item=self::token_item($data['services'][$service]??null,$state['services'][$service]['secret'],$started,$tier);if(!$item)return self::remember_error($state,$lock,self::error('commercial_batch_incomplete',502));$next[$service]=$item;}
            $policy=$data['license_policy']??($tier==='pro'?'dated':'free');
            if(!in_array($policy,$tier==='pro'?['dated','legacy_existing']:['free'],true))return self::remember_error($state,$lock,self::error('commercial_batch_incomplete',502));
            $state['services']=$next;$state['status']='active';$state['license_binding']=self::binding($license);$state['license_policy']=$policy;unset($state['retry_after'],$state['last_connection_error']);
            if(!self::save($state,$lock))return self::error('commercial_state_persist_failed');
            delete_option(self::DISCONNECTED);
            return $activate===true?self::persist_license($license):true;
        }finally{if(is_array($proof))delete_transient('smg_commercial_proof_'.$proof['challenge_id']);smg_ai_release_lock_record($lock);}
    }
    /** Preserve the last sanitized failure inside the sealed installation record. */
    private static function remember_error(array $state,array $lock,$error) {
        $data=$error->get_error_data();$data=is_array($data)?$data:[];
        $safe=['status'=>max(400,min(599,(int)($data['status']??503))),'retryable'=>!empty($data['retryable'])];
        if(is_string($data['request_id']??null)&&preg_match('/^[a-f0-9-]{36}$/Di',$data['request_id']))$safe['request_id']=$data['request_id'];
        if(is_int($data['registry_http_status']??null)&&$data['registry_http_status']>=100&&$data['registry_http_status']<=599)$safe['registry_http_status']=$data['registry_http_status'];
        $state['last_connection_error']=['code'=>sanitize_key($error->get_error_code()),'data'=>$safe];
        self::save($state,$lock);
        return $error;
    }
    private static function pending_error(array $state) {
        $last=$state['last_connection_error']??null;
        $remaining=max(1,min(60,(int)($state['retry_after']??0)-time()));
        if(is_array($last)&&is_string($last['code']??null)&&preg_match('/^[a-z0-9_]{3,80}$/D',$last['code'])&&is_array($last['data']??null)) {
            $data=$last['data'];$data['local_retry_after']=$remaining;
            return new WP_Error($last['code'],__('The last connection attempt failed. Retry from the license page.','seo-magico'),$data);
        }
        return self::error('commercial_connection_pending',429,true,['local_retry_after'=>$remaining]);
    }
    /** Actual signed access state; connected() retains its installation-record semantics. */
    public static function session_ready() {return self::configured()&&!self::disconnected()&&self::fresh(self::read(),self::license());}
    private static function persist_license($license) {
        // Preserve the existing option format for compatibility with the commercial updater.
        if(get_option('smg_license_key','')!==$license)update_option('smg_license_key',$license,false);
        return get_option('smg_license_key','')===$license?true:self::error('commercial_license_persist_failed',503,true);
    }
    public static function token($service) {
        if(!self::configured()||self::disconnected()||!in_array($service,self::SERVICES,true))return self::error('commercial_disabled');
        $license=self::license();$state=self::read();
        if(!self::fresh($state,$license)){$r=self::connect();if(is_wp_error($r))return $r;$state=self::read();}
        return self::fresh($state,$license)?$state['services'][$service]['token']:self::error('commercial_session_incomplete',403);
    }
    /** Revoke only VNext installation access, not a customer's purchased seat. */
    public static function revoke($manual=false) {
        if(!self::configured()||!current_user_can('manage_options'))return self::error('commercial_forbidden',403);
        $lock=self::lock();if(!$lock)return self::error('commercial_busy',409);
        try{$state=self::read();if(!self::valid_state($state)||($state['status']??'')==='release_pending')return self::error('commercial_state_invalid',409);
            if($manual!==true&&($state['retry_after']??0)>time())return self::pending_error($state);
            $state['status']='revocation_pending';$state['retry_after']=time()+60;if(!self::save($state,$lock))return self::error('commercial_state_persist_failed');
            $data=self::call('revoke',array_merge(self::payload($state),['registration_fingerprint'=>$state['fingerprint']]));if(is_wp_error($data))return $data;
            if(true!==($data['revoked']??false)||$lock!==smg_ai_read_option_direct(self::LOCK)||$lock['expires_at']<=time())return self::error('commercial_revoke_incomplete',502);
            if(!delete_option(self::OPTION))return self::error('commercial_state_persist_failed');
            update_option(self::DISCONNECTED,true,false);return true;
        }finally{smg_ai_release_lock_record($lock);}
    }
    public static function release_license($manual=false) {
        if(!self::configured()||!current_user_can('manage_options')||($license=self::license())===''||!self::license_valid_format($license))return self::error('commercial_forbidden',403);
        $lock=self::lock();if(!$lock)return self::error('commercial_busy',409);
        $proof=null;
        try{
            $state=self::read();
            if(!self::valid_state($state)||($state['license_policy']??'')==='legacy_existing'||!in_array($state['status']??'',['active','release_pending'],true)||!hash_equals(self::binding($license),(string)($state['license_binding']??'')))return self::error('commercial_state_invalid',409);
            if($manual!==true&&($state['retry_after']??0)>time())return self::pending_error($state);
            $state['status']='release_pending';$state['retry_after']=time()+60;
            if(!self::save($state,$lock))return self::error('commercial_state_persist_failed');
            $proof=self::prepare_proof($state,$license,'release');if(!$proof)return self::error('commercial_proof_unavailable');
            $data=self::call('release',array_merge(self::payload($state),['registration_fingerprint'=>$state['fingerprint'],'proof'=>$proof]));
            if(is_wp_error($data))return $data;
            if(true!==($data['released']??false)||true!==($data['revoked']??false)||$lock!==smg_ai_read_option_direct(self::LOCK)||$lock['expires_at']<=time())return self::error('commercial_release_incomplete',502);
            if(!delete_option('smg_license_key')&&get_option('smg_license_key','')!=='')return self::error('commercial_state_persist_failed');
            delete_option('smg_active_product_id');delete_option('smg_pro_license_state');delete_option('smg_core_data_hash');
            return delete_option(self::OPTION)?true:self::error('commercial_state_persist_failed');
        }finally{if(is_array($proof))delete_transient('smg_commercial_proof_'.$proof['challenge_id']);smg_ai_release_lock_record($lock);}
    }
    public static function can_release_license() {
        if(!self::configured()||($license=self::license())==='')return false;
        $state=self::read();return self::valid_state($state)&&($state['license_policy']??'')!=='legacy_existing'&&in_array($state['status']??'',['active','release_pending'],true)&&hash_equals(self::binding($license),(string)($state['license_binding']??''));
    }
    public static function disconnected() { return (bool)get_option(self::DISCONNECTED,false); }
    public static function is_legacy_existing() {
        $state=self::read();return self::configured()&&self::valid_state($state)&&($state['license_policy']??'')==='legacy_existing';
    }
    public static function has_configured_ai_key() {
        if ('openrouter' === get_option('smg_ai_active_provider','gemini')) {
            return function_exists('smg_or_saved_key') && '' !== smg_or_saved_key();
        }
        return function_exists('smg_get_gemini_api_key') && function_exists('smg_gemini_access_key_format_valid') && smg_gemini_access_key_format_valid(smg_get_gemini_api_key());
    }
    public static function maybe_renew() {
        if(!self::configured()||!current_user_can('manage_options')||get_option(self::DISCONNECTED,false))return;
        if(($_SERVER['REQUEST_METHOD']??'GET')!=='GET')return;
        // Only renew on SEO Magic screens or editors with an existing connection.
        // No registration on install, frontend, cron or arbitrary admin pages.
        if(function_exists('wp_doing_ajax')&&wp_doing_ajax())return;
        $page=isset($_GET['page'])&&is_string($_GET['page'])?sanitize_key(wp_unslash($_GET['page'])):'';
        $plugin_page=($page==='seo-magico'||strpos($page,'smg-')===0)&&strpos($page,'smg-vnext-qa')!==0&&strpos($page,'smg-vnext-preview')!==0;
        $existing=self::connected();
        if(!$plugin_page&&(!$existing||!in_array($GLOBALS['pagenow']??'',['post.php','post-new.php','edit.php','upload.php'],true)))return;
        // A previously saved Gemini key / license is an existing configured service;
        // first-time users still opt in by saving/testing their key or activating Pro.
        if(!$existing&&self::license()===''&&!self::has_configured_ai_key())return;
        if(!self::fresh(self::read(),self::license(),90))self::connect();
    }
    public static function menu() {
        if(self::configured())add_options_page(__('SEO Magic service connection','seo-magico'),__('SEO Magic service connection','seo-magico'),'manage_options','smg-vnext-commercial',[__CLASS__,'render']);
    }
    public static function render() {
        if(!self::configured()||!current_user_can('manage_options'))wp_die(esc_html__('Not available.','seo-magico'));
        echo '<div class="wrap"><h1>'.esc_html__('SEO Magic service connection','seo-magico').'</h1><p>'.esc_html__('Connect sends your site address and installation proof to SEO Magic. If Pro is installed, it checks your existing license without creating another activation. AI requests use your Gemini key.','seo-magico').'</p><p>'.esc_html(self::session_ready()?__('Connected','seo-magico'):__('Not connected','seo-magico')).'</p>';
        if(isset($_GET['smg_commercial_result'])&&is_string($_GET['smg_commercial_result']))echo '<p>'.esc_html(sanitize_key(wp_unslash($_GET['smg_commercial_result']))).'</p>';
        foreach(['connect'=>__('Connect or renew','seo-magico'),'revoke'=>__('Disconnect service (keeps purchased license)','seo-magico')] as $action=>$label){if($action==='revoke'&&!self::valid_state(self::read()))continue;echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="smg_vnext_commercial_'.esc_attr($action).'">';wp_nonce_field('smg_vnext_commercial_'.$action);submit_button($label,$action==='connect'?'primary':'secondary');echo '</form>';}
        echo '</div>';
    }
    public static function handle_connect(){self::handle('connect');}
    public static function handle_revoke(){self::handle('revoke');}
    private static function handle($action){if(!self::configured()||!current_user_can('manage_options')||($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die(esc_html__('Not available.','seo-magico'),'', ['response'=>403]);check_admin_referer('smg_vnext_commercial_'.$action);$r=$action==='connect'?self::connect(null,false,true):self::revoke(true);wp_safe_redirect(add_query_arg(['page'=>'smg-vnext-commercial','smg_commercial_result'=>is_wp_error($r)?$r->get_error_code():'success'],admin_url('options-general.php')));exit;}
}
if(function_exists('add_action')){
    add_action('rest_api_init',[SMG_VNext_Commercial_Client::class,'proof_route']);
    add_action('admin_menu',[SMG_VNext_Commercial_Client::class,'menu']);
    add_action('admin_init',[SMG_VNext_Commercial_Client::class,'maybe_renew'],8);
    add_action('admin_post_smg_vnext_commercial_connect',[SMG_VNext_Commercial_Client::class,'handle_connect']);
    add_action('admin_post_smg_vnext_commercial_revoke',[SMG_VNext_Commercial_Client::class,'handle_revoke']);
}
