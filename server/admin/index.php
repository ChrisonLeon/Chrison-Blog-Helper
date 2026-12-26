<?php
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors','0');
require dirname(__DIR__).'/core.php';
require dirname(__DIR__).'/src/AdminImages.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
session_name('CBH_ADMIN_2027');
$secure=cbh_cfg('admin.secure_cookie',true)!==false;
session_set_cookie_params(['lifetime'=>0,'path'=>rtrim(dirname($_SERVER['SCRIPT_NAME']??'/admin/index.php'),'/').'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Strict']);
session_start();
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function adm_csrf(){return $_SESSION['csrf']??($_SESSION['csrf']=bin2hex(random_bytes(32)));}
function adm_check(){if(!is_string($_POST['csrf']??null)||!hash_equals(adm_csrf(),$_POST['csrf'])){http_response_code(403);exit('请求验证失败');}}
function adm_audit($action,$target=''){cbh_query('INSERT INTO '.cbh_table('admin_audit').' (admin_id,action,target,created_at) VALUES (?,?,?,NOW())',[(int)$_SESSION['admin_id'],$action,substr((string)$target,0,100)]);}
function adm_flash($msg,$page='dashboard',$extra=''){$_SESSION['flash']=$msg;header('Location: ?page='.rawurlencode($page).$extra);exit;}
function adm_binding_tab($value){return in_array($value,['bound','unbound','login-only'],true)?$value:'bound';}
function adm_users_sort($value){return $value==='pushed'?'pushed':'created';}
function adm_users_flash($msg){
    $p=max(1,min(10000,(int)($_POST['p']??1)));
    adm_flash($msg,'users','&binding='.adm_binding_tab($_POST['binding']??null).'&sort='.adm_users_sort($_POST['sort']??null).'&p='.$p);
}
function adm_count($table,$where=''){return (int)cbh_fetch('SELECT COUNT(*) AS n FROM '.cbh_table($table).$where)['n'];}
// UI-only labels: preserve the original numeric fields and their business semantics.
function adm_status_badge($value,$kind){
    $maps=[
        'forward_status'=>[
            '0'=>['未记录结果（旧记录）','neutral','历史默认值，未记录明确转发结果'],
            '1'=>['转发成功','success','中央已确认博客端返回成功'],
            '2'=>['转发未成功','warning','中央未确认转发成功，可能发送前被阻止、失败或结果不确定；不代表博客一定未收到'],
            '3'=>['尚未转发','neutral','中央已记录业务，通常是未配置博客接口，也可能尚未更新最终转发结果'],
        ],
        'result'=>[
            '0'=>['未成功','warning','接口操作或转发未确认成功，也包括未配置博客而未转发'],
            '1'=>['成功','success','日志记录的对应操作成功（例如登录、配置保存、上传或转发）'],
        ],
        'task_state'=>[
            'success'=>['成功','success','已确认推送成功'],
            'blocked'=>['发送前阻止','warning','业务请求尚未发送，须先核对阻止原因'],
            'uncertain'=>['结果不确定','danger','未获得成功确认，V1 不可直接重发'],
            'sending'=>['发送中','info','正在发送；异常退出超过五分钟可标记待核对'],
        ],
    ];
    $code=is_scalar($value)?(string)$value:'';
    list($label,$tone,$tip)=$maps[$kind][$code]??['未知状态'.($code!==''?'（'.$code.'）':''),'neutral','未知历史状态；保留原记录，不推断结果'];
    return '<span class="status-pill status-'.h($tone).'" data-status-code="'.h($code).'" title="'.h($tip).'">'.h($label).'</span>';
}
// Calculate user-level dates before sorting/pagination. Login refreshes session
// creation, so preserve the earliest available evidence across existing tables.
// Push time means the user's latest recorded business submission, not success
// or an administrator's retry. Legacy steps timestamps remain usable.
function adm_user_history_sql(){
    $parts=[];
    foreach(['user_config','session','log','steps','status','talk','upload_owner'] as $table){
        $created="MIN(CASE WHEN created_at>='1000-01-01 00:00:00' THEN created_at END)";
        $pushed='NULL';
        if(in_array($table,['steps','status','talk'],true)){
            $pushed="MAX(CASE WHEN created_at>='1000-01-01 00:00:00' THEN created_at END)";
        }elseif($table==='user_config'){
            $pushed="MAX(CASE WHEN last_push_at>='1000-01-01 00:00:00' THEN last_push_at END)";
        }
        $parts[]='SELECT openid,'.$created.' AS created_at,'.$pushed.' AS pushed_at FROM '.cbh_table($table).' GROUP BY openid';
    }
    return 'SELECT openid,MIN(created_at) AS created_at,MAX(pushed_at) AS pushed_at FROM ('.implode(' UNION ALL ',$parts).') AS evidence GROUP BY openid';
}
function adm_table($rows,$cols){
    echo '<div class="table-scroll"><table><thead><tr>';foreach($cols as $label)echo '<th>'.h($label).'</th>';echo '</tr></thead><tbody>';
    foreach($rows as $row){echo '<tr>';foreach($cols as $key=>$label)echo '<td>'.(in_array($key,['forward_status','result'],true)?adm_status_badge($row[$key]??null,$key):h($row[$key]??'—')).'</td>';echo '</tr>';}
    if(!$rows)echo '<tr><td colspan="'.count($cols).'" class="empty">暂无记录</td></tr>';
    echo '</tbody></table></div>';
}
function adm_page_rows($table,$fields,$page,$where='',$params=[]){
    return cbh_query('SELECT '.$fields.' FROM '.cbh_table($table).$where.' ORDER BY id DESC LIMIT 51 OFFSET '.(($page-1)*50),$params)->fetchAll();
}
function adm_pages($section,$p,$more,$extra=''){
    echo '<div class="pagination">'; if($p>1)echo '<a href="?page='.h($section).'&amp;p='.($p-1).h($extra).'">上一页</a>';
    echo '<span>第 '.h($p).' 页</span>';if($more)echo '<a href="?page='.h($section).'&amp;p='.($p+1).h($extra).'">下一页</a>';echo '</div>';
}
function adm_hidden($op){echo '<input type="hidden" name="csrf" value="'.h(adm_csrf()).'"><input type="hidden" name="op" value="'.h($op).'">';}
$msg='';
$logged=isset($_SESSION['admin_id'],$_SESSION['last_seen'])&&time()-(int)$_SESSION['last_seen']<1800;
if(!$logged)unset($_SESSION['admin_id'],$_SESSION['username'],$_SESSION['last_seen']);
// Separate authenticated thumbnail response. Release the PHP session lock before
// decoding so parallel lazy-loaded thumbnails do not block other admin actions.
if(array_key_exists('image_thumb',$_GET)){
    if(!$logged){http_response_code(403);exit;}
    session_write_close();
    try{$thumbnail=cbh_admin_image_thumbnail($_GET['image_thumb']);}
    catch(Throwable $e){$thumbnail=null;}
    if($thumbnail===null){http_response_code(404);exit;}
    header('Content-Type: image/jpeg');
    header('Content-Length: '.strlen($thumbnail));
    echo $thumbnail;
    exit;
}

$page=is_string($_GET['page']??null)?$_GET['page']:'dashboard';
$nav=['dashboard'=>'仪表盘','users'=>'用户与博客','steps'=>'微信运动','status'=>'心情明细','talk'=>'说说明细','tasks'=>'推送任务','logs'=>'业务日志','images'=>'图片存储','settings'=>'系统设置','audit'=>'操作审计'];
if(!isset($nav[$page]))$page='dashboard';
$p=max(1,min(10000,(int)($_GET['p']??1)));
try {
    if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
        adm_check();$op=$_POST['op']??'';
        if($op==='login'&&!$logged){
            $name=is_string($_POST['username']??null)?trim($_POST['username']):'';
            $pass=is_string($_POST['password']??null)?$_POST['password']:'';
            cbh_rate_limit('admin-login:'.cbh_client_ip(),8);
            $row=cbh_fetch('SELECT id,username,password_hash FROM '.cbh_table('admin').' WHERE username=?',[$name]);
            if($row&&strlen($pass)<=72&&password_verify($pass,$row['password_hash'])){
                session_regenerate_id(true);$_SESSION=['admin_id'=>$row['id'],'username'=>$row['username'],'last_seen'=>time(),'csrf'=>bin2hex(random_bytes(32))];
                adm_audit('login');adm_flash('登录成功');
            }
            $msg='账号或密码不正确';
        }elseif($logged){
            if($op==='logout'){adm_audit('logout');$_SESSION=[];session_destroy();header('Location: ./');exit;}
            if($op==='mark_uncertain'){
                $id=(int)($_POST['id']??0);cbh_query('UPDATE '.cbh_table('push_task')." SET state='uncertain',last_error='发送过程异常退出，结果待核对',updated_at=NOW() WHERE id=? AND state='sending' AND updated_at<NOW()-INTERVAL 5 MINUTE",[$id]);
                adm_audit('mark_uncertain',$id);adm_flash('已处理超时发送任务；V1 仍禁止重试','tasks');
            }
            if($op==='retry'){$id=(int)($_POST['id']??0);adm_audit('retry',$id);adm_flash(cbh_retry_task($id),'tasks');}
            if($op==='user_control'){
                $openid=is_string($_POST['openid']??null)?$_POST['openid']:'';
                if(!preg_match('/^[A-Za-z0-9_-]{6,64}$/D',$openid))adm_users_flash('用户 ID 不合法');
                $mode=$_POST['mode']??'';
                if($mode==='revoke'){cbh_query('DELETE FROM '.cbh_table('session').' WHERE openid=?',[$openid]);adm_audit('revoke_session',$openid);adm_users_flash('已撤销登录会话');}
                if(!in_array($mode,['suspend','resume'],true))adm_users_flash('操作不合法');
                cbh_query('INSERT INTO '.cbh_table('user_control').' (openid,suspended,updated_at) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE suspended=VALUES(suspended),updated_at=NOW()',[$openid,$mode==='suspend'?1:0]);
                adm_audit($mode,$openid);adm_users_flash($mode==='suspend'?'已暂停用户服务':'已恢复用户服务');
            }
            if($op==='protocol'){
                $openid=is_string($_POST['openid']??null)?$_POST['openid']:'';
                $config=cbh_get_user_config($openid);
                if(!cbh_config_ready($config))adm_users_flash('该用户尚未配置博客');
                if(($_POST['mode']??'')!=='probe')adm_users_flash('协议由中央自动识别，不允许手动降级');
                list($protocol,$probe)=cbh_discover_protocol($openid,$config,10,true);
                if(!$probe[0])adm_users_flash('协议探测失败，禁止降级，请检查博客配置或网络');
                adm_audit('protocol_probe',$openid);adm_users_flash($protocol===2?'已验证 V2 安全协议':'已确认旧版插件，保持 V1 兼容');
            }
            if($op==='password'){
                $r=cbh_fetch('SELECT password_hash FROM '.cbh_table('admin').' WHERE id=?',[$_SESSION['admin_id']]);
                $old=is_string($_POST['old']??null)?$_POST['old']:'';$new=is_string($_POST['new']??null)?$_POST['new']:'';
                if(!$r||!password_verify($old,$r['password_hash'])||strlen($new)<12||strlen($new)>72)adm_flash('原密码错误或新密码长度不符合要求','settings');
                cbh_query('UPDATE '.cbh_table('admin').' SET password_hash=? WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$_SESSION['admin_id']]);session_regenerate_id(true);adm_audit('password_change');adm_flash('密码已更新','settings');
            }
        }else{http_response_code(403);exit('请重新登录');}
    }
    if($logged){$_SESSION['last_seen']=time();$msg=$_SESSION['flash']??'';unset($_SESSION['flash']);}
}catch(Throwable $e){$msg='操作未完成，请检查数据库连接与迁移状态';cbh_write_log('error','admin',['type'=>get_class($e)]);}
?><!doctype html><html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>目的地 · 中央管理</title><link rel="stylesheet" href="style.css?v=2027.0.1-admin.3"></head><body>
<?php if(!$logged): ?>
<main class="login"><div class="login-box"><div class="brand">Destination <span>2027</span></div><h1>中央管理后台</h1><p>登录以管理博客连接与推送服务</p><?php if($msg):?><div class="message"><?=h($msg)?></div><?php endif;?>
<form method="post"><?php adm_hidden('login');?><label>管理员账号<input name="username" autocomplete="username" required maxlength="80"></label><label>密码<input type="password" name="password" autocomplete="current-password" required></label><button class="primary">登录</button></form></div></main>
<?php else: ?>
<div class="shell"><aside><div class="brand">Destination <span>2027</span></div><div class="sub">中央管理服务</div><nav><?php foreach($nav as $key=>$label):?><a class="<?=$page===$key?'active':''?>" href="?page=<?=h($key)?>"><?=h($label)?></a><?php endforeach;?></nav><form method="post"><?php adm_hidden('logout');?><button class="ghost">退出登录</button></form></aside><main class="workspace"><header><div><div class="sub">Chrison Blog Helper</div><h1><?=h($nav[$page])?></h1></div><div class="user"><?=h($_SESSION['username'])?></div></header>
<?php if($msg):?><div class="message"><?=h($msg)?></div><?php endif;?>
<?php try {
if($page==='dashboard'){
    $users=(int)cbh_fetch('SELECT COUNT(*) n FROM (SELECT openid FROM '.cbh_table('user_config').' UNION SELECT openid FROM '.cbh_table('session').') u')['n'];$active=adm_count('session',' WHERE expires_at>NOW()');$counts=[];$series=[];$success=0;$attempted=0;
    foreach(['steps'=>'运动','status'=>'心情','talk'=>'说说'] as $t=>$label){
        $stat=cbh_fetch('SELECT COUNT(*) n, SUM(forward_status=1) ok, SUM(forward_status IN (1,2)) attempted, SUM(created_at>=CURRENT_DATE) today FROM '.cbh_table($t));
        $counts[$label]=(int)$stat['n'];$success+=(int)$stat['ok'];$attempted+=(int)$stat['attempted'];
        $series[$label]=(int)$stat['today'];
    }
    $rate=$attempted?round(100*$success/$attempted,1).'%':'—';
    $pending=['sending'=>0,'blocked'=>0,'uncertain'=>0];
    foreach(cbh_query('SELECT state,COUNT(*) n FROM '.cbh_table('push_task')." WHERE state IN ('blocked','uncertain','sending') GROUP BY state")->fetchAll() as $r)$pending[$r['state']]=(int)$r['n'];
    $cards=['已知用户'=>$users,'有效会话'=>$active,'历史业务记录'=>array_sum($counts),'今日业务'=>array_sum($series),'推送成功率'=>$rate,'待核对任务'=>array_sum($pending)];
    echo '<div class="cards">';
    foreach($cards as $k=>$v){
        echo '<article><span>'.h($k).'</span><strong>'.h($v).'</strong>';
        if($k==='待核对任务'){
            echo '<div class="task-breakdown" aria-label="待核对任务分类">';
            foreach(['sending'=>'发送中','blocked'=>'发送前阻止','uncertain'=>'结果不确定'] as $state=>$label){
                echo '<a class="task-count task-'.$state.'" href="?page=tasks&amp;state='.$state.'" data-task-count="'.$state.'" title="查看'.h($label).'任务">'.h($label).' <b>'.h($pending[$state]).'</b></a>';
            }
            echo '</div><p class="sub task-explanation">尚未确认推送成功，包含正常发送中的任务；不等同于失败数。</p>';
        }
        echo '</article>';
    }
    echo '</div>';
    echo '<section><h2>今日业务分布</h2>';foreach($series as $k=>$v){$pct=array_sum($series)?round(100*$v/array_sum($series)):0;echo '<div class="bar-row"><span>'.h($k).'</span><div class="track"><i style="width:'.$pct.'%"></i></div><b>'.h($v).'</b></div>';}echo '<p class="sub">成功率按已有转发结果的记录统计（转发成功 / 转发成功与未成功），不含尚未转发的记录。</p></section>';
    $trend=[];
    foreach(range(6,0) as $days){$date=date('Y-m-d',strtotime('-'.$days.' days'));$trend[$date]=0;}
    foreach(['steps','status','talk'] as $t){foreach(cbh_query('SELECT DATE(created_at) d,COUNT(*) n FROM '.cbh_table($t).' WHERE created_at>=CURRENT_DATE - INTERVAL 6 DAY GROUP BY DATE(created_at)')->fetchAll() as $r){if(isset($trend[$r['d']]))$trend[$r['d']]+=(int)$r['n'];}}
    echo '<section><h2>近 7 日业务趋势</h2><div class="trend">';$max=max(1,max($trend));foreach($trend as $d=>$n)echo '<div><b>'.$n.'</b><div class="column"><i style="height:'.round(100*$n/$max).'%"></i></div><span>'.h(substr($d,5)).'</span></div>';echo '</div></section>';
}elseif($page==='users'){
    $binding=adm_binding_tab($_GET['binding']??null);
    $sort=adm_users_sort($_GET['sort']??null);
    $known=' FROM (SELECT openid FROM '.cbh_table('user_config').' UNION SELECT openid FROM '.cbh_table('session').') u LEFT JOIN '.cbh_table('user_config').' c ON c.openid=u.openid';
    // Partition the complete, deduplicated population into exactly three groups.
    // A missing configuration is different from an existing but incomplete one.
    // An existing configuration takes precedence regardless of session expiry.
    $categoryExpr="CASE WHEN c.openid IS NULL THEN 'login-only' WHEN OCTET_LENGTH(c.api_url)>0 AND OCTET_LENGTH(c.secret)>0 THEN 'bound' ELSE 'unbound' END";
    $tabs=['bound'=>['已绑定博客',0],'unbound'=>['未完成绑定',0],'login-only'=>['仅登录用户',0]];
    foreach(cbh_query('SELECT '.$categoryExpr.' AS category,COUNT(*) n'.$known.' GROUP BY category')->fetchAll() as $r){
        $tabs[$r['category']][1]=(int)$r['n'];
    }
    $configuredCount=$tabs['bound'][1]+$tabs['unbound'][1];
    // MySQL/MariaDB DESC places NULL dates last. Equal times use only internal
    // config/session row IDs as stable tie-breakers, never the user's OpenID.
    $order=($sort==='pushed'?'history.pushed_at DESC,':'').'history.created_at DESC,(c.id IS NULL) ASC,c.id DESC,s.id DESC';
    $rows=cbh_query('SELECT u.openid,c.blog_type,c.site_url,history.created_at,history.pushed_at,COALESCE(x.suspended,0) suspended'.$known.' LEFT JOIN '.cbh_table('session').' s ON s.openid=u.openid LEFT JOIN '.cbh_table('user_control').' x ON x.openid=u.openid LEFT JOIN ('.adm_user_history_sql().') history ON history.openid=u.openid WHERE ('.$categoryExpr.')=? ORDER BY '.$order.' LIMIT 51 OFFSET '.(($p-1)*50),[$binding])->fetchAll();
    $more=count($rows)>50;$visible=array_slice($rows,0,50);
    echo '<section><h2>博客绑定</h2><div class="user-tabs" role="navigation" aria-label="博客绑定分类">';
    foreach($tabs as $key=>$tab){
        echo '<a class="user-tab'.($binding===$key?' active':'').'" href="?page=users&amp;binding='.$key.'&amp;sort='.$sort.'"'.($binding===$key?' aria-current="page"':'').'>'.h($tab[0]).' <span class="tab-count">'.h($tab[1]).'</span></a>';
    }
    echo '</div><p class="sub user-source-summary">博客配置表：<b>'.h($configuredCount).'</b> 人（已绑定 + 未完成绑定）；另外 <b>'.h($tabs['login-only'][1]).'</b> 人会话表有记录、配置表无记录（含已过期会话）。三类合计 <b>'.h($configuredCount+$tabs['login-only'][1]).'</b> 人，按 OpenID 去重。</p><div class="user-sort" role="navigation" aria-label="用户排序"><span class="sub">排序方式</span>';
    foreach(['created'=>'创建时间 · 最新优先','pushed'=>'最近推送 · 最新优先'] as $key=>$label){
        echo '<a class="user-sort-option'.($sort===$key?' active':'').'" href="?page=users&amp;binding='.$binding.'&amp;sort='.$key.'"'.($sort===$key?' aria-current="true"':'').'>'.h($label).'</a>';
    }
    echo '</div><p class="sub">已绑定：接口地址与授权密令均已填写，不代表博客连通；未完成绑定：已有配置记录，但信息不完整；仅登录：没有配置记录，不代表未使用过小程序其他功能。创建时间为最早可查时间，并非微信注册时间。最近推送包含运动、心情和说说的提交（含未成功或未转发），无记录排在最后。</p><div class="table-scroll"><table><thead><tr><th>用户</th><th>博客</th><th>地址</th><th'.($sort==='created'?' aria-sort="descending"':'').'>创建时间'.($sort==='created'?' ↓':'').'</th><th'.($sort==='pushed'?' aria-sort="descending"':'').'>最近推送时间'.($sort==='pushed'?' ↓':'').'</th><th>协议</th><th>用户状态 / 操作</th></tr></thead><tbody>';
    foreach($visible as $r){
        $config=$binding==='bound'?cbh_get_user_config($r['openid']):null;
        $ready=cbh_config_ready($config);$protocol=$ready?cbh_protocol_for($r['openid'],$config):0;
        $context='<input type="hidden" name="binding" value="'.h($binding).'"><input type="hidden" name="sort" value="'.h($sort).'"><input type="hidden" name="p" value="'.h($p).'">';
        echo '<tr><td>'.h($r['openid']).'</td><td>'.h($ready?($r['blog_type']??'未知'):($binding==='login-only'?'仅登录':'未完成绑定')).'</td><td>'.h($ready?cbh_safe_url_for_log($r['site_url']??''):'—').'</td><td class="date-cell">'.h($r['created_at']??'—').'</td><td class="date-cell">'.h($r['pushed_at']??'—').'</td><td>'.($ready?([0=>'待探测',1=>'V1（旧版兼容）',2=>'V2（安全）'][$protocol]??'待探测'):'—').'</td><td>';
        if($ready){echo '<form method="post">';adm_hidden('protocol');echo $context.'<input type="hidden" name="openid" value="'.h($r['openid']).'"><input type="hidden" name="mode" value="probe"><button>重新探测</button></form>';}
        echo '<form method="post">';adm_hidden('user_control');echo $context.'<input type="hidden" name="openid" value="'.h($r['openid']).'"><button name="mode" value="'.($r['suspended']?'resume':'suspend').'">'.($r['suspended']?'恢复服务':'暂停服务').'</button> <button name="mode" value="revoke">撤销会话</button></form></td></tr>';
    }
    if(!$visible)echo '<tr><td colspan="7" class="empty">暂无'.h($tabs[$binding][0]).'记录</td></tr>';
    echo '</tbody></table></div>';adm_pages($page,$p,$more,'&binding='.$binding.'&sort='.$sort);echo '</section>';
}elseif(in_array($page,['steps','status','talk','logs','audit'],true)){
    $spec=[
      'steps'=>['steps','id,openid,steps,step_date,forward_status,created_at',['id'=>'ID','openid'=>'用户','steps'=>'步数','step_date'=>'日期','forward_status'=>'转发状态','created_at'=>'时间']],
      'status'=>['status','id,openid,emoji_name,emoji,custom_text,forward_status,created_at',['id'=>'ID','openid'=>'用户','emoji_name'=>'心情','emoji'=>'Emoji','custom_text'=>'自定义文字','forward_status'=>'转发状态','created_at'=>'时间']],
      'talk'=>['talk','id,openid,title,content,tags,location_name,forward_status,created_at',['id'=>'ID','openid'=>'用户','title'=>'标题','content'=>'正文','tags'=>'标签','location_name'=>'位置','forward_status'=>'转发状态','created_at'=>'时间']],
      'logs'=>['log','id,openid,action,result,created_at',['id'=>'ID','openid'=>'用户','action'=>'接口','result'=>'结果','created_at'=>'时间']],
      'audit'=>['admin_audit','id,admin_id,action,target,created_at',['id'=>'ID','admin_id'=>'管理员','action'=>'操作','target'=>'目标','created_at'=>'时间']]
    ];list($t,$fields,$cols)=$spec[$page];$where='';$params=[];$extra='';
    if($page!=='audit'){$q=is_string($_GET['openid']??null)?trim($_GET['openid']):'';if($q!==''){$where=' WHERE openid=?';$params=[$q];$extra='&openid='.rawurlencode($q);}echo '<form class="filter" method="get"><input type="hidden" name="page" value="'.h($page).'"><input name="openid" placeholder="精确查询 OpenID" value="'.h($q).'"><button>查询</button></form>';}
    $rows=adm_page_rows($t,$fields,$p,$where,$params);echo '<section>';
    if(in_array($page,['steps','status','talk'],true))echo '<p class="sub status-legend">转发成功：已确认博客端成功；转发未成功：未获得成功确认（可能失败、被阻止或结果不确定）；尚未转发：一般是未配置博客，或尚未更新最终结果。中央业务记录均已保存。</p>';
    elseif($page==='logs')echo '<p class="sub status-legend">成功 / 未成功表示该条日志对应操作的记录结果。未成功包含未配置博客导致未转发，并不表示中央业务数据丢失。</p>';
    adm_table(array_slice($rows,0,50),$cols);adm_pages($page,$p,count($rows)>50,$extra);echo '</section>';
    if($page==='logs'){
        $day=is_string($_GET['day']??null)?$_GET['day']:date('Y-m-d');if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$day))$day=date('Y-m-d');
        $file=dirname(__DIR__).'/storage/logs/cbh-'.$day.'.log';$events=[];
        if(is_file($file)&&!is_link($file)){
            $stream=fopen($file,'rb');$size=filesize($file);if($size>131072)fseek($stream,-131072,SEEK_END);
            while(($line=fgets($stream))!==false){if(preg_match('/^\[([^]]+)\]\[([a-z]+)\]\[([a-z_0-9]+)\]/',$line,$m))$events[]=['time'=>$m[1],'level'=>$m[2],'event'=>$m[3]];}
            fclose($stream);
        }
        echo '<section><h2>运行日志事件（最近 100 条）</h2><form class="filter" method="get"><input type="hidden" name="page" value="logs"><input type="date" name="day" value="'.h($day).'"><button>查询</button></form><p class="sub">仅显示事件元信息，历史日志原文可能含隐私，不在 Web 中暴露。</p>';adm_table(array_reverse(array_slice($events,-100)),['time'=>'时间','level'=>'级别','event'=>'事件']);echo '</section>';
    }
}elseif($page==='tasks'){
    $state=is_string($_GET['state']??null)?$_GET['state']:'';
    $where=in_array($state,['success','blocked','uncertain','sending'],true)?' WHERE state=?':'';$params=$where?[$state]:[];
    $rows=adm_page_rows('push_task','id,openid,action,protocol,state,attempts,last_error,updated_at',$p,$where,$params);
    echo '<section><h2>任务记录</h2><p class="sub">发送中异常退出的任务需人工核对。V1 结果不确定时禁止重试。</p><form class="filter" method="get"><input type="hidden" name="page" value="tasks"><select name="state">';
    foreach([''=>'全部','success'=>'成功','blocked'=>'发送前阻止','uncertain'=>'结果不确定','sending'=>'发送中'] as $k=>$l)echo '<option value="'.h($k).'"'.($state===$k?' selected':'').'>'.h($l).'</option>';echo '</select><button>筛选</button></form><div class="table-scroll"><table><thead><tr><th>ID</th><th>用户</th><th>类型</th><th>协议</th><th>状态</th><th>次数</th><th>说明</th><th>时间</th><th>操作</th></tr></thead><tbody>';
    foreach(array_slice($rows,0,50) as $r){echo '<tr>';foreach(['id','openid','action','protocol','state','attempts','last_error','updated_at'] as $k)echo '<td>'.($k==='state'?adm_status_badge($r[$k],'task_state'):h($r[$k])).'</td>';echo '<td>';if($r['state']==='blocked'||($r['state']==='uncertain'&&(int)$r['protocol']===2)){echo '<form method="post">';adm_hidden('retry');echo '<input type="hidden" name="id" value="'.h($r['id']).'"><button>安全重试</button></form>';}elseif($r['state']==='sending'&&strtotime($r['updated_at'])<time()-300){echo '<form method="post">';adm_hidden('mark_uncertain');echo '<input type="hidden" name="id" value="'.h($r['id']).'"><button>标记待核对</button></form>';}else echo '—';echo '</td></tr>';}
    echo '</tbody></table></div>';adm_pages($page,$p,count($rows)>50,'&state='.rawurlencode($state));echo '</section>';
}elseif($page==='images'){
    $month=$_GET['month']??date('Ym');
    if(!cbh_admin_image_month($month))$month=date('Ym');
    $rows=cbh_admin_image_rows($month);
    $size=array_sum(array_column($rows,'bytes'));
    $visible=array_slice($rows,($p-1)*50,50);
    echo '<section class="image-library"><h2>图片资源</h2><form class="filter" method="get"><input type="hidden" name="page" value="images"><label class="image-month-label" for="image-month">月份</label><input id="image-month" name="month" value="'.h($month).'" pattern="[0-9]{6}" maxlength="6" placeholder="YYYYMM"><button>查询月份</button></form>';
    echo '<div class="image-summary"><strong>共 '.count($rows).' 张</strong><span>· '.round($size/1048576,2).' MB</span><span class="sub">点击缩略图预览原图</span></div>';
    if(!$visible)echo '<div class="empty image-empty">该页暂无图片</div>';
    else {
        echo '<div class="image-grid">';
        foreach($visible as $row){
            $relative=$month.'/'.$row['name'];
            $original='../uploads/'.rawurlencode($month).'/'.rawurlencode($row['name']);
            $thumb='?image_thumb='.rawurlencode($relative);
            echo '<article class="image-card"><a class="image-thumb" data-image-preview href="'.h($original).'" target="_blank" rel="noopener noreferrer" aria-label="预览 '.h($row['name']).'"><img src="'.h($thumb).'" loading="lazy" decoding="async" alt="缩略图不可用，可打开原图"><span class="image-thumb-fallback" hidden>缩略图不可用<br>点击查看原图</span></a>';
            echo '<div class="image-meta"><a class="image-name" data-image-preview href="'.h($original).'" target="_blank" rel="noopener noreferrer">'.h($row['name']).'</a><div class="image-details"><span>'.h(round($row['bytes']/1024,1)).' KB</span><time>'.h(date('Y-m-d H:i:s',$row['modified'])).'</time></div></div></article>';
        }
        echo '</div>';
    }
    adm_pages($page,$p,count($rows)>$p*50,'&month='.rawurlencode($month));
    echo '<p class="sub">仅浏览原有图片，不删除、不改写文件。超大或损坏图片可能无法生成缩略图。</p></section>';
    if($visible):
?>
<dialog id="image-preview" class="image-preview" aria-labelledby="preview-title">
    <div class="preview-header"><div><h2 id="preview-title">图片预览</h2><p id="preview-count" class="preview-count"></p></div><button type="button" id="preview-close" aria-label="关闭预览">关闭 ×</button></div>
    <div class="preview-stage" id="preview-stage"><img id="preview-image" alt="原图预览" hidden><p id="preview-error" class="preview-loading" aria-live="polite">正在加载原图…</p></div>
    <div class="preview-toolbar">
        <div class="preview-group"><button type="button" id="preview-prev">上一张</button><button type="button" id="preview-next">下一张</button></div>
        <div class="preview-group"><button type="button" id="preview-zoom-out" aria-label="缩小">−</button><button type="button" id="preview-fit" aria-label="恢复适应窗口">适应窗口</button><button type="button" id="preview-zoom-in" aria-label="放大">＋</button><span id="preview-scale" class="preview-scale">100%</span></div>
        <a id="preview-open" class="preview-open" target="_blank" rel="noopener noreferrer">新窗口打开</a>
    </div>
    <div class="preview-link"><input id="preview-url" type="url" readonly aria-label="原图 URL"><button type="button" id="preview-copy">复制链接</button></div>
    <p id="preview-message" class="preview-message" role="status" aria-live="polite"></p>
</dialog>
<script src="images.js" defer></script>
<?php endif;
}else{
    echo '<section><h2>运行状态</h2>';adm_table([['k'=>'版本','v'=>CBH_VERSION],['k'=>'PHP','v'=>PHP_VERSION],['k'=>'数据库','v'=>cbh_db()->getAttribute(PDO::ATTR_SERVER_VERSION)],['k'=>'cURL','v'=>function_exists('curl_init')?'可用':'缺失'],['k'=>'图片目录','v'=>is_writable(cbh_uploads_dir())?'可写':'不可写'],['k'=>'HTTP 推送','v'=>cbh_cfg('security.allow_http',false)?'允许':'禁止'],['k'=>'公开地址','v'=>cbh_cfg('public_base_url','未显式配置')]],['k'=>'配置','v'=>'状态']);echo '</section><section><h2>修改管理员密码</h2><form method="post" class="password">';adm_hidden('password');echo '<label>当前密码<input type="password" name="old" required autocomplete="current-password"></label><label>新密码（至少 12 位）<input type="password" name="new" required minlength="12" autocomplete="new-password"></label><button class="primary">更新密码</button></form></section>';
}
}catch(Throwable $e){echo '<div class="message">读取失败，请确认数据库迁移已完成。</div>';cbh_write_log('error','admin_read',['type'=>get_class($e)]);}
?></main></div><?php endif;?></body></html>
