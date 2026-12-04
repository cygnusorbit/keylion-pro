<?php
define('ABSPATH','/');
function __($s,$d=''){return $s;} function get_option($k,$d=false){return $d;}
function wp_parse_args($a,$d){return array_merge($d,(array)$a);}
function sanitize_text_field($s){return trim(strip_tags((string)$s));} function sanitize_textarea_field($s){return trim(strip_tags((string)$s));}
require 'includes/class-keylion-rn.php';
$f=0;function ok($c,$m){global $f; echo ($c?'PASS ':'FAIL ').$m."\n"; if(!$c)$f++;}
$d=KeyLion_RN::defaults();
ok(count($d['notices'])===4,'four notice slots by default');
$s=KeyLion_RN::sanitize(array('discount'=>'250','show_days'=>'-4','notices'=>array(array('enabled'=>'1','when'=>'sideways','days'=>'9999','subject'=>'<b>Hi</b>','body'=>"a\nb"))));
ok($s['discount']===100.0,'discount capped at 100');
ok($s['show_days']===0,'negative show_days -> 0');
ok($s['enabled']===0,'unticked = off');
ok(count($s['notices'])===4,'always four slots');
ok($s['notices'][0]['when']==='before','bad "when" falls back');
ok($s['notices'][0]['days']===365,'days capped at 365');
ok($s['notices'][0]['subject']==='Hi','subject has no tags');
ok($s['notices'][1]['days']===7 && $s['notices'][1]['when']==='before','missing slot takes the default');
ok(KeyLion_RN::mask('ABCD-EFGH-IJKL-MNOP')==='••••MNOP','key masked to last four');
ok(KeyLion_RN::mask('')==='','empty key stays empty');
ok(KeyLion_RN::is_renewable(array('expires_at'=>'2030-01-01 00:00:00','status'=>'active'))===true,'dated key renewable');
ok(!KeyLion_RN::is_renewable(array('expires_at'=>null,'status'=>'active')),'lifetime key not renewable');
ok(!KeyLion_RN::is_renewable(array('expires_at'=>'2030-01-01 00:00:00','status'=>'disabled')),'disabled key not renewable');
define('DAY_IN_SECONDS',86400);
ok(KeyLion_RN::days_left(array('expires_at'=>gmdate('Y-m-d H:i:s',time()+5*86400+3600)))===5,'5 days left');
ok(KeyLion_RN::days_left(array('expires_at'=>gmdate('Y-m-d H:i:s',time()-2*86400-3600)))<0,'ended key is negative');
exit($f?1:0);
