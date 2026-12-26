<?php
if(!defined('ABSPATH'))exit;
add_action('admin_menu', function () {
    add_options_page('Blog Helper', 'Blog Helper', 'manage_options', 'blog-helper', 'blog_helper_settings_page');
});

add_action('admin_init', function () {
    // 一键重新生成密钥
    if (isset($_POST['blog_helper_regenerate']) && current_user_can('manage_options') && check_admin_referer('blog_helper_regenerate')) {
        $options = get_option('blog_helper_options', []);
        $options['secret_key'] = wp_generate_password(32, false, false);
        update_option('blog_helper_options', $options);
        add_settings_error('blog_helper', 'regenerated', '授权密令已重新生成，请更新小程序「我的」页中的密钥。', 'updated');
    }
    // 说说分类ID设置
    register_setting('blog_helper_settings', 'blog_helper_options', array(
        'sanitize_callback' => 'blog_helper_sanitize_options',
    ));
});

function blog_helper_sanitize_options($input)
{
    $out = (array) get_option('blog_helper_options', array());
    $out['storys_mid'] = isset($input['storys_mid']) ? absint($input['storys_mid']) : 0;
    $out['lightbox'] = empty($input['lightbox']) ? 0 : 1;
    $out['require_v2']=1; // Historical option retained; runtime always requires V2.
    if(isset($input['storys_author']))$out['storys_author']=absint($input['storys_author']);
    return $out;
}

function blog_helper_settings_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $options = get_option('blog_helper_options', []);
    $secret = isset($options['secret_key']) ? $options['secret_key'] : '';
    $rest = rest_url('blog-helper/v1/push');
    $restFallback = home_url('/index.php?rest_route=/blog-helper/v1/push');
    settings_errors('blog_helper');
    ?>
    <div class="wrap">
        <h1>Blog Helper 设置</h1>
        <p>小程序「目的地-Destination博客助手」推送对接配置。把下面的两项填入小程序「我的」页并保存即可。
           📖 <a href="https://chrison.cn/work/520.html" target="_blank">完整使用文档（新标签打开）</a></p>
        <p><img src="<?php echo esc_url(plugins_url('assets/qrcode.jpeg', BLOG_HELPER_FILE)); ?>"
                alt="小程序码" style="width:160px;height:160px;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,.12)" /><br>
           <span class="description">微信扫码直接打开小程序</span></p>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">接口地址</th>
                <td><code><?php echo esc_html($rest); ?></code><br>
                    <p class="description">如提示接口 404，请改用：<code><?php echo esc_html($restFallback); ?></code></p>
                </td>
            </tr>
            <tr>
                <th scope="row">授权密令</th>
                <td><code><?php echo esc_html($secret); ?></code></td>
            </tr>
        </table>
        <form method="post">
            <?php wp_nonce_field('blog_helper_regenerate'); ?>
            <p><button type="submit" name="blog_helper_regenerate" value="1" class="button button-secondary"
                       onclick="return confirm('重新生成后旧密钥立即失效，需要同步更新小程序端，确定吗？');">重新生成密钥</button></p>
        </form>
        <h2>说说发布设置</h2>
        <form method="post" action="options.php">
            <?php settings_fields('blog_helper_settings'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="storys_mid">说说分类ID</label></th>
                    <td>
                        <input name="blog_helper_options[storys_mid]" id="storys_mid" type="number" min="0"
                               value="<?php echo esc_attr(isset($options['storys_mid']) ? $options['storys_mid'] : 0); ?>" class="small-text" />
                        <p class="description">小程序「说说」发射后会发布为该分类下的文章。在「文章 → 分类目录」中把鼠标移到分类上，状态栏链接里的 <code>tag_ID=XX</code> 即为分类ID。留空或填 0 则说说无法发射。</p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">图片灯箱链接</th>
                    <td>
                        <label>
                            <input name="blog_helper_options[lightbox]" type="checkbox" value="1"
                                   <?php checked(!isset($options['lightbox']) || !empty($options['lightbox'])); ?> />
                            点击说说图片查看原图
                        </label>
                        <p class="description">开启后说说文章里的图片会包一层指向原图的链接：主题自带灯箱时会接管弹出大图；无灯箱的主题点击则在浏览器新标签页打开原图。仅影响之后新发射的说说。</p>
                    </td>
                </tr>
                <tr><th scope="row">发布作者 ID</th><td><input type="number" min="1" name="blog_helper_options[storys_author]" value="<?php echo esc_attr($options['storys_author']??1); ?>"><p class="description">必须具备发布文章权限。</p></td></tr>
                <tr><th scope="row">安全协议</th><td>V2（强制启用，由中央服务器自动识别）</td></tr>
            </table>
            <?php submit_button('保存设置'); ?>
        </form>

        <h2>前端调用（短代码）</h2>
        <p>把下面的短代码粘贴到文章、页面或小工具中即可展示小程序推送的数据（支持 <code>openid</code> 属性按用户筛选，如 <code>[blog_helper_status openid="oXxxx"]</code>）：</p>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">最新步数</th>
                <td>
                    <code id="bh-code-steps" style="user-select:all">[blog_helper_steps]</code>
                    <button type="button" class="button button-small" onclick="bhCopyCode('bh-code-steps', this)">复制</button>
                    <p class="description">可选属性：label（前缀文字）、unit（单位）、show_date（是否显示时间 yes/no）</p>
                </td>
            </tr>
            <tr>
                <th scope="row">最新心情状态</th>
                <td>
                    <code id="bh-code-status" style="user-select:all">[blog_helper_status]</code>
                    <button type="button" class="button button-small" onclick="bhCopyCode('bh-code-status', this)">复制</button>
                    <p class="description">可选属性：size（图标像素，默认40）、show_name（是否显示状态名 yes/no）。心情图标为白色线稿，短代码已自动衬深色底显示</p>
                </td>
            </tr>
            <tr>
                <th scope="row">模板函数（主题 PHP 中调用）</th>
                <td>
                    <code id="bh-code-php" style="user-select:all">&lt;?php $s = blog_helper_get_latest_steps(); echo $s ? $s['steps'] : 0; ?&gt;</code>
                    <button type="button" class="button button-small" onclick="bhCopyCode('bh-code-php', this)">复制</button>
                    <p class="description">另有 blog_helper_get_latest_status()（含 icon_url）、blog_helper_status_icon_url($emoji_id)</p>
                </td>
            </tr>
        </table>
        <script>
            function bhCopyCode(id, btn) {
                var text = document.getElementById(id).innerText;
                var done = function () { btn.textContent = '已复制'; setTimeout(function () { btn.textContent = '复制'; }, 1500); };
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(text).then(done);
                } else {
                    var ta = document.createElement('textarea');
                    ta.value = text; document.body.appendChild(ta); ta.select();
                    document.execCommand('copy'); document.body.removeChild(ta); done();
                }
                return false;
            }
        </script>

        <h2>数据表</h2>
        <p>启用时已自动创建（无需手动连数据库）：<code><?php echo esc_html($GLOBALS['wpdb']->prefix); ?>blog_helper_wechat</code>（运动明细）、
            <code>…blog_helper_status</code>（心情状态明细）、<code>…blog_helper_log</code>（日志）。停用插件不会删除数据。</p>
    </div>
    <?php
}
