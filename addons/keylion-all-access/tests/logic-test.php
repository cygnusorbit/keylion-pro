<?php
define('ABSPATH','/'); 
function __($s,$d=''){return $s;} function absint($n){return abs((int)$n);} 
function get_option($k,$d=false){return $d;} function wp_parse_args($a,$d){return array_merge($d,(array)$a);}
class KeyLion_Licenses{ static $st='active'; static function effective_status($l){return self::$st;} }
require 'includes/class-keylion-aa.php';
$f=0;function ok($c,$m){global $f; echo ($c?'PASS ':'FAIL ').$m."\n"; if(!$c)$f++;}
$p=KeyLion_AA::sanitize_pass(array('enabled'=>'1','mode'=>'bogus','limit'=>'-5','period'=>'decade','member_discount'=>'250','products'=>array(5=>'1',0=>'1',7=>'0')));
ok($p['mode']==='products','bad mode falls back');
ok($p['limit']===0,'negative limit -> 0');
ok($p['period']==='month','bad period falls back');
ok($p['member_discount']===100.0,'discount capped at 100');
ok($p['products']===array(5),'only ticked, non-zero product ids');
ok(KeyLion_AA::sanitize_pass(array())['enabled']===0,'unchecked = off');
$l=array('settings'=>'{"aa_state":"renewed"}');
ok(KeyLion_AA::pass_state($l)==='renewed','renewed flag read');
$l=array('settings'=>'{"aa_state":"hacked"}');
ok(KeyLion_AA::pass_state($l)==='active','unknown flag ignored');
KeyLion_Licenses::$st='disabled'; ok(KeyLion_AA::pass_state(array('settings'=>''))==='invalid','disabled = invalid');
KeyLion_Licenses::$st='expired'; ok(KeyLion_AA::pass_state(array('settings'=>''))==='expired','expired');
exit($f?1:0);
