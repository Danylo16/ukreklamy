<?php
/** Telegram API migration, sanitized failure classification, and safe retry policy. */
if (!defined('ABSPATH')) exit;
final class UKR_Telegram_Reliability {
    const MAP = 'ukr_telegram_chat_migrations_v117';
    const LAST = 'ukr_telegram_last_delivery_v117';
    const HEALTH = 'ukr_telegram_health_v117';
    const PAUSE = 'ukr_telegram_pause_until_v117';

    static function valid_id($id): bool {
        return is_string($id) && preg_match('/^-?[0-9]{1,20}$/D', $id) && $id !== '0';
    }
    static function resolve(string $id): string {
        $map = get_option(self::MAP, []);
        if (!is_array($map)) return $id;
        $seen = [];
        for ($i=0; $i<12; $i++) {
            if (isset($seen[$id]) || !isset($map[$id]) || !self::valid_id($map[$id])) break;
            $seen[$id] = true;
            $id = $map[$id];
        }
        return $id;
    }
    static function remember(string $old, string $new): bool {
        if (!self::valid_id($old) || !self::valid_id($new) || $old === $new || self::resolve($new) === $old) return false;
        $map = get_option(self::MAP, []);
        if (!is_array($map)) $map = [];
        $map[$old] = $new;
        update_option(self::MAP, $map, false);
        return self::resolve($old) === self::resolve($new);
    }
    static function classify($response): array {
        if (is_wp_error($response)) {
            // WP_Error messages can contain URLs or secrets; retain only an allowlisted code.
            return ['ok'=>false,'error'=>'network_error','retry'=>0,'migrate'=>'','permanent'=>false];
        }
        $http = (int)wp_remote_retrieve_response_code($response);
        $json = json_decode(wp_remote_retrieve_body($response), true, 512, JSON_BIGINT_AS_STRING);
        $json = is_array($json) ? $json : [];
        $code = (int)($json['error_code'] ?? $http);
        $params = $json['parameters'] ?? [];
        $params = is_array($params) ? $params : [];
        $migrate = (string)($params['migrate_to_chat_id'] ?? '');
        $retry = max(0, (int)($params['retry_after'] ?? 0));
        $ok = $http === 200 && ($json['ok'] ?? false) === true;
        return ['ok'=>$ok,'error'=>$ok ? '' : 'telegram_http_'.$http.'_code_'.$code,
            'retry'=>$code===429 ? max(1,$retry ?: 60) : 0,
            'migrate'=>!$ok && $code===400 && self::valid_id($migrate) ? $migrate : '',
            'permanent'=>!$ok && in_array($code,[400,401,403,404],true) && !self::valid_id($migrate)];
    }
    static function request(string $token, string $method, array $body = []): array {
        $response = wp_remote_post('https://api.telegram.org/bot'.rawurlencode($token).'/'.$method,[
            'timeout'=>12,'redirection'=>0,'body'=>$body,
        ]);
        return self::classify($response);
    }
    static function deliver(string $token, string $id, string $message, array $already = []): array {
        $id = self::resolve($id);
        $result = self::request($token,'sendMessage',['chat_id'=>$id,'text'=>$message]);
        if ($result['migrate'] !== '' && self::remember($id,$result['migrate'])) {
            $id = self::resolve($id);
            if (isset($already[$id])) return ['ok'=>true,'id'=>$id,'error'=>'','retry'=>0,'migrate'=>'','permanent'=>false];
            $result = self::request($token,'sendMessage',['chat_id'=>$id,'text'=>$message]);
        }
        $result['id'] = $id;
        if ($result['ok']) update_option(self::LAST,time(),false);
        if ($result['retry'] > 0) update_option(self::PAUSE,max((int)get_option(self::PAUSE,0),time()+$result['retry']),false);
        return $result;
    }
    static function delay(int $attempts): int {
        return min(3600, 300 * (2 ** min(4,max(0,$attempts-1))));
    }
    static function alert(int $id): void {
        global $wpdb;
        $lock=hash('sha256',DB_NAME.'|'.get_current_blog_id().'|ukr-email-alert|'.$id);
        if ((string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',$lock))!=='1') return;
        try {
            if (get_post_meta($id,'_ukr_alert_accepted',true) ||
                !in_array(get_post_meta($id,'_ukr_status',true),['pending','failed'],true)) return;
            $recipient = defined('UKR_LEAD_ALERT_EMAIL') ? (string)UKR_LEAD_ALERT_EMAIL : (string)get_option('admin_email');
            if (!is_email($recipient)) return;
            $url = admin_url('post.php?post='.$id.'&action=edit');
            if (wp_mail($recipient,'UKreklamy: заявка #'.$id.' не доставлена в Telegram',
                "Перевірте актуальний статус заявки в захищеній адмінпанелі: ".$url)) {
                update_post_meta($id,'_ukr_alert_accepted',time());
            }
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
        }
    }
    static function health(string $token): void {
        $last = get_option(self::HEALTH,[]);
        if ((int)get_option(self::PAUSE,0)>time() || (is_array($last) && (int)($last['checked']??0)>time()-3600)) return;
        $r = $token === '' ? ['ok'=>false,'error'=>'not_configured'] : self::request($token,'getMe');
        update_option(self::HEALTH,['checked'=>time(),'ok'=>$r['ok'],'error'=>$r['error']],false);
    }
}
