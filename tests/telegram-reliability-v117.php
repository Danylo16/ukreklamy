<?php
// Self-contained contract tests: fake WordPress transport and options; no real messages.
define('ABSPATH', __DIR__);
$options=[]; $responses=[]; $requests=[];
function get_option($key,$default=false){global $options;return $options[$key]??$default;}
function update_option($key,$value,$autoload=null){global $options;$options[$key]=$value;return true;}
function is_wp_error($r){return $r instanceof RuntimeException;}
function wp_remote_retrieve_response_code($r){return $r['code'];}
function wp_remote_retrieve_body($r){return json_encode($r['json']);}
function wp_remote_post($url,$args){global $responses,$requests;$requests[]=$args['body'];if(!$responses)throw new RuntimeException('Unexpected request');return array_shift($responses);}
require __DIR__.'/../wp-content/plugins/ukreklamy-core/class-ukr-telegram-reliability.php';
function check($condition,$name){if(!$condition)throw new RuntimeException($name);echo "PASS $name\n";}
function response($code,$json){return compact('code','json');}
function reset_state(){global $options,$responses,$requests;$options=[];$responses=[];$requests=[];}
$success=response(200,['ok'=>true]);
$migration=response(400,['ok'=>false,'error_code'=>400,'parameters'=>['migrate_to_chat_id'=>-1001234567890]]);
reset_state();
$responses=[$migration,$success];
$r=UKR_Telegram_Reliability::deliver('fake','-123','test');
check($r['ok'] && $r['id']==='-1001234567890','migration retries new destination');
check(array_column($requests,'chat_id')===['-123','-1001234567890'],'two exact API requests');
check(UKR_Telegram_Reliability::resolve('-123')==='-1001234567890','migration persisted');
$responses=[$success]; $requests=[];
check(UKR_Telegram_Reliability::deliver('fake','-123','test')['ok'] && count($requests)===1 && $requests[0]['chat_id']==='-1001234567890','future sends use saved mapping');
reset_state();
$responses=[$migration];
$r=UKR_Telegram_Reliability::deliver('fake','-123','test',['-1001234567890'=>true]);
check($r['ok'] && count($requests)===1,'migration does not duplicate already delivered destination');
reset_state();
$responses=[response(429,['ok'=>false,'error_code'=>429,'parameters'=>['retry_after'=>120]])];
$r=UKR_Telegram_Reliability::deliver('fake','-123','test');
check(!$r['ok'] && !$r['permanent'] && $r['retry']===120 && get_option(UKR_Telegram_Reliability::PAUSE)>=time()+119,'rate limit pause');
$r=UKR_Telegram_Reliability::classify(response(401,['ok'=>false,'error_code'=>401]));
check($r['permanent'] && !$r['ok'],'invalid token classification');
$r=UKR_Telegram_Reliability::classify(response(503,['ok'=>false]));
check(!$r['permanent'] && !$r['ok'],'temporary failure classification');
$r=UKR_Telegram_Reliability::classify(new RuntimeException('secret token in URL'));
check($r['error']==='network_error' && !$r['permanent'],'transport errors are sanitized');
check(UKR_Telegram_Reliability::delay(1)===300 && UKR_Telegram_Reliability::delay(2)===600 && UKR_Telegram_Reliability::delay(24)===3600,'bounded exponential backoff');
reset_state();
check(UKR_Telegram_Reliability::remember('-123','-456') && !UKR_Telegram_Reliability::remember('-456','-123'),'migration cycle rejected');
