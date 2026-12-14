<?php
/** Safe Telegram diagnostics and explicit, authorized test delivery. Never exposes secrets. */
if (!defined('ABSPATH')) exit;

final class UKR_Telegram_Diagnostics {
    public const SLUG = 'ukr-telegram-diagnostics';
    public static function boot(): void {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_post_ukr_telegram_test', [__CLASS__, 'test_delivery']);
    }
    public static function menu(): void {
        add_submenu_page('ukr-homepage', 'Telegram та заявки', 'Telegram та заявки', 'manage_options', self::SLUG, [__CLASS__, 'page']);
    }
    public static function config(): array {
        $token = defined('UKR_TELEGRAM_TOKEN') ? trim((string) UKR_TELEGRAM_TOKEN) : '';
        $ids = defined('UKR_TELEGRAM_CHAT_IDS') ? explode(',', (string) UKR_TELEGRAM_CHAT_IDS) : [];
        $ids = array_values(array_unique(array_filter(array_map('trim', $ids), static fn($x) => preg_match('/^-?[0-9]+$/', $x))));
        return ['token' => $token, 'ids' => $ids];
    }
    public static function send_test(): bool {
        $cfg = self::config();
        if (!$cfg['token'] || !$cfg['ids']) return false;
        $text = 'UKreklamy — тестове сповіщення. Перевірка доставки з адмінпанелі WordPress. Це не заявка клієнта.';
        $ok = true;
        $errors = [];
        if ((int)get_option(UKR_Telegram_Reliability::PAUSE,0)>time()) {
            update_option('ukr_telegram_test_errors_v117',['telegram_rate_limited'],false);
            return false;
        }
        foreach (array_unique(array_map([UKR_Telegram_Reliability::class,'resolve'],$cfg['ids'])) as $id) {
            if ((int)get_option(UKR_Telegram_Reliability::PAUSE,0)>time()) {
                $ok=false; $errors[]='telegram_rate_limited'; break;
            }
            $result=UKR_Telegram_Reliability::deliver($cfg['token'],$id,$text);
            if (!$result['ok']) { $ok=false; $errors[]=$result['error']; }
        }
        update_option('ukr_telegram_test_errors_v117',array_unique($errors),false);
        return $ok;
    }
    public static function test_delivery(): void {
        if (!current_user_can('manage_options')) wp_die('Недостатньо прав.');
        check_admin_referer('ukr_telegram_test');
        $result = self::send_test() ? 'sent' : 'failed';
        wp_safe_redirect(add_query_arg('ukr_test', $result, admin_url('admin.php?page='.self::SLUG)));
        exit;
    }
    public static function page(): void {
        if (!current_user_can('manage_options')) wp_die('Недостатньо прав.');
        $cfg = self::config();
        $cron = wp_next_scheduled(UKR_Core::HOOK);
        $health = get_option(UKR_Telegram_Reliability::HEALTH,[]);
        $last = (int)get_option(UKR_Telegram_Reliability::LAST,0);
        $map = get_option(UKR_Telegram_Reliability::MAP,[]);
        $errors = get_option('ukr_telegram_test_errors_v117',[]);
        $oldest = get_posts(['post_type'=>'ukr_lead','post_status'=>'private','numberposts'=>1,
            'meta_query'=>[['key'=>'_ukr_status','value'=>['pending','failed'],'compare'=>'IN']],
            'orderby'=>'date','order'=>'ASC']);
        $pending = get_posts([
            'post_type' => 'ukr_lead', 'post_status' => 'private', 'numberposts' => 25,
            'meta_query' => [['key' => '_ukr_status', 'value' => 'pending']],
        ]);
        $failed = get_posts([
            'post_type' => 'ukr_lead', 'post_status' => 'private', 'numberposts' => 25,
            'meta_query' => [['key' => '_ukr_status', 'value' => 'failed']],
        ]);
        ?>
        <div class="wrap" style="max-width:920px">
          <h1>Telegram — стан інтеграції UKreklamy</h1>
          <p>Секретний токен і Chat ID не відображаються. Тест відправляється лише після натискання кнопки адміністратором.</p>
          <?php $result = sanitize_key($_GET['ukr_test'] ?? ''); if (in_array($result, ['sent', 'failed'], true)): ?>
            <div class="notice <?php echo $result==='sent'?'notice-success':'notice-error'; ?>"><p><?php echo esc_html($result==='sent'?'Telegram підтвердив доставку тестового повідомлення до всіх налаштованих чатів.':'Telegram не підтвердив доставку до всіх чатів. Перевірте токен, Chat ID, права бота й журнали Docker.'); ?></p></div>
          <?php endif; ?>
          <table class="widefat striped"><tbody>
            <tr><th>Остання перевірка getMe (не перевіряє доставку в чат)</th><td><?php echo !empty($health['checked']) ? esc_html(wp_date('d.m.Y H:i',(int)$health['checked']).' — '.(!empty($health['ok'])?'OK':($health['error']??'unknown'))) : 'Ще не виконано'; ?></td></tr>
            <tr><th>Остання підтверджена відправка (включно з тестовою)</th><td><?php echo $last ? esc_html(wp_date('d.m.Y H:i',$last)) : 'Ще не зафіксовано'; ?></td></tr>
            <tr><th>Відомі міграції Chat ID</th><td><?php echo is_array($map)?count($map):0; ?></td></tr>
            <tr><th>Найстаріша недоставлена заявка</th><td><?php echo $oldest ? esc_html(get_the_date('d.m.Y H:i',$oldest[0])) : 'Немає'; ?></td></tr>
            <tr><th>Помилки останнього тесту</th><td><?php echo is_array($errors)&&$errors ? esc_html(implode(', ',$errors)) : 'Не зафіксовано'; ?></td></tr>
            <tr><th>Резервний email</th><td><?php echo is_email(defined('UKR_LEAD_ALERT_EMAIL') ? (string)UKR_LEAD_ALERT_EMAIL : (string)get_option('admin_email')) ? 'Адреса налаштована (доставку потрібно перевірити)' : 'Не налаштовано'; ?></td></tr>
            <tr><th>Токен у серверній конфігурації</th><td><?php echo $cfg['token'] ? 'Налаштований' : 'Відсутній'; ?></td></tr>
            <tr><th>Chat ID</th><td><?php echo $cfg['ids'] ? esc_html(count($cfg['ids']).' чат(ів) налаштовано') : 'Не налаштовано'; ?></td></tr>
            <tr><th>Повторна відправка WP-Cron</th><td><?php echo $cron ? esc_html('Заплановано: '.wp_date('d.m.Y H:i', $cron)) : 'Не заплановано — перевірте активацію плагіна'; ?></td></tr>
            <tr><th>Заявки зі статусом «Очікує» (перші 25)</th><td><?php echo (int)count($pending); ?><?php echo count($pending)===25?' (може бути більше)':''; ?></td></tr>
            <tr><th>Заявки, що потребують ручного повтору (перші 25)</th><td><?php echo (int)count($failed); ?><?php echo count($failed)===25?' (може бути більше)':''; ?></td></tr>
          </tbody></table>
          <p>Наявність токена не означає, що Telegram його приймає. Для перевірки натисніть кнопку.</p>
          <?php if ($cfg['token'] && $cfg['ids']): ?>
          <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="ukr_telegram_test">
            <?php wp_nonce_field('ukr_telegram_test'); ?>
            <?php submit_button('Надіслати одне тестове повідомлення у Telegram', 'secondary'); ?>
          </form>
          <?php endif; ?>
          <p><strong>Важливо:</strong> WP-Cron запускається від відвідувань сайту; інтервал перевірки 5 хвилин. Email після 5 хвилин залежить від фактичного запуску cron і поштового транспорту. На production рекомендовано налаштувати системний cron для стабільних повторних спроб. У розділі «Заявки» є кнопка ручного повтору для недоставлених заявок.</p>
        </div>
        <?php
    }
}
UKR_Telegram_Diagnostics::boot();
