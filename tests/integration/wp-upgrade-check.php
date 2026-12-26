<?php
// Runs via WP-CLI on the isolated WordPress fixture; no production credentials or data.
if(!defined('ABSPATH')||!defined('WP_CLI')||!WP_CLI||getenv('CBH_TEST_UPGRADE')!=='1')exit(2);
global $wpdb;
$phase=getenv('CBH_UPGRADE_PHASE');$file=getenv('CBH_UPGRADE_SNAPSHOT');
if(strpos($file,'/opt/cbh-test/.test-runtime/')!==0)exit(2);
$tables=['wechat','status','log'];
$rows=function($table)use($wpdb){return $wpdb->get_results('SELECT * FROM '.$wpdb->prefix.'blog_helper_'.$table.' ORDER BY id',ARRAY_A);};
$posts=function(){return get_posts(['post_type'=>'post','s'=>'CBH integration','numberposts'=>-1,'orderby'=>'ID','order'=>'ASC']);};
$postFields=function($p){return ['ID'=>$p->ID,'title'=>$p->post_title,'content'=>$p->post_content,'author'=>$p->post_author,'status'=>$p->post_status];};
$options=get_option('blog_helper_options');
if($phase==='before'){
    $snapshot=['options'=>$options,'rows'=>[],'posts'=>array_map($postFields,$posts())];
    foreach($tables as $table)$snapshot['rows'][$table]=$rows($table);
    if(!file_put_contents($file,wp_json_encode($snapshot)))exit(2);
    echo "Captured isolated WordPress legacy data and configuration\n";return;
}
if($phase!=='after')exit(2);
$snapshot=json_decode(file_get_contents($file),true);
if($options!==$snapshot['options'])throw new RuntimeException('Legacy settings or secret changed');
if(get_option('blog_helper_schema_version')!=='2027.0.1')throw new RuntimeException('Automatic schema migration not completed');
foreach($tables as $table){
    $current=$rows($table);
    foreach($snapshot['rows'][$table] as $old){$matched=false;foreach($current as $row){if(array_intersect_key($row,$old)===$old){$matched=true;break;}}if(!$matched)throw new RuntimeException('Legacy row changed: '.$table);}
    if($table!=='log'&&count($current)!==count($snapshot['rows'][$table])+1)throw new RuntimeException('Duplicate or missing new record: '.$table);
}
$current=array_map($postFields,$posts());
if(count($current)!==2)throw new RuntimeException('Unexpected posts after upgrade');
foreach($snapshot['posts'] as $old)if(!in_array($old,$current,true))throw new RuntimeException('Historical post changed');
if((int)$wpdb->get_var('SELECT COUNT(*) FROM '.$wpdb->prefix.'blog_helper_receipt')!==3)throw new RuntimeException('Unexpected receipt count');
echo "PASS WordPress in-place file upgrade: historical rows/settings/posts retained; automatic schema migration and V2 idempotence\n";
