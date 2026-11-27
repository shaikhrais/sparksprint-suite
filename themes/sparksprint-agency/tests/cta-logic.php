<?php
// Standalone synthetic tests, no WordPress or site access.
define('ABSPATH', '/tmp/synthetic-wordpress/');
define('OBJECT', 'OBJECT');
class WP_Post {
    public string $post_status;
    public string $post_password;
    public function __construct($status,$password) { $this->post_status=$status; $this->post_password=$password; }
}
$GLOBALS['pages']=array();
$GLOBALS['shortcodes']=array();
function add_action($hook,$callback) {}
function add_shortcode($name,$callback) { $GLOBALS['shortcodes'][$name]=$callback; }
function get_page_by_path($slug,$output,$type) { return $GLOBALS['pages'][$slug]??null; }
function get_permalink($page) { return 'https://synthetic.example/free-audit/'; }
function __($v,$domain) { return $v; }
function shortcode_atts($defaults,$given,$tag) { return array_merge($defaults,$given); }
function esc_url($v) { return htmlspecialchars($v,ENT_QUOTES); }
function esc_html($v) { return htmlspecialchars($v,ENT_QUOTES); }
require dirname(__DIR__).'/functions.php';
$pass=0;
function verify($condition,$label) {global $pass; if (!$condition) throw new RuntimeException($label); ++$pass;}
$cb=$GLOBALS['shortcodes']['sparksprint_agency_audit_cta'];
verify($cb()==='','missing target hidden');
$GLOBALS['pages']['free-audit']=new WP_Post('draft','');
verify($cb()==='','draft target hidden');
$GLOBALS['pages']['free-audit']=new WP_Post('private','');
verify($cb()==='','private target hidden');
$GLOBALS['pages']['free-audit']=new WP_Post('publish','password');
verify($cb()==='','password protected target hidden');
$GLOBALS['pages']['free-audit']=new WP_Post('publish','');
verify(str_contains($cb(),'https://synthetic.example/free-audit/'),'public target link rendered');
verify(str_contains($cb(array('label'=>'<trial>')),'&lt;trial&gt;'),'label escaped');
unset($GLOBALS['pages']['free-audit']);
$GLOBALS['pages']['free-website-marketing-audit']=new WP_Post('publish','');
verify(str_contains($cb(),'https://synthetic.example/free-audit/'),'legacy public slug supported');
echo "$pass CTA logic tests passed; synthetic WordPress stubs.\n";
