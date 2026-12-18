<?php
/**
 * Plugin Name: K2 ระบบบุคลากร (ทดลอง)
 * Description: ทดลองระบบบุคลากรด้วยข้อมูลสมมติจากเมนูเครื่องมือ สำหรับผู้ดูแลเท่านั้น
 * Version: 1.2.0
 * Requires at least: 5.8
 * Update URI: https://github.com/zxcasd121-design/k2-personnel-demo
 * Requires PHP: 7.4
 */
defined('ABSPATH') || exit;
add_action('admin_menu', function () {
    add_management_page('K2 ระบบบุคลากร', 'K2 ระบบบุคลากร', 'manage_options', 'k2-personnel-demo', function () {
        if (!current_user_can('manage_options')) wp_die('ไม่มีสิทธิ์');
        if (current_user_can('update_plugins')) {
            echo '<div class="wrap"><h2>อัปเดตออนไลน์</h2><form method="post">';
            wp_nonce_field('k2_check_update');
            submit_button('ตรวจสอบรุ่นล่าสุดบน GitHub', 'secondary', 'k2_check');
            echo '</form>';
            if (isset($_POST['k2_check'])) {
                check_admin_referer('k2_check_update');
                $release = k2_demo_release();
                $installed = get_file_data(__FILE__, array('version'=>'Version'))['version'];
                if (!$release) {
                    echo '<p>ยังตรวจสอบรุ่นไม่ได้ กรุณาตรวจการเชื่อมต่อและไฟล์เผยแพร่บน GitHub</p>';
                } else {
                    echo '<p>รุ่นที่ติดตั้ง ' . esc_html($installed) . ' • รุ่นล่าสุด ' . esc_html($release['version']) . '</p>';
                    if (version_compare($release['version'], $installed, '<=')) {
                        echo '<p>คุณใช้รุ่นล่าสุดแล้ว</p>';
                    } else {
                        delete_site_transient('update_plugins');
                        echo '<a href="' . esc_url(network_admin_url('update-core.php')) . '">ไปหน้าอัปเดต WordPress</a>';
                    }
                }
            }
            echo '</div>';
        }
        $url = add_query_arg('action', 'k2_personnel_preview', admin_url('admin-ajax.php'));
        echo '<div class="wrap"><h1>K2 ระบบบุคลากร (ทดลอง)</h1><p>ใช้ข้อมูลสมมติเท่านั้น รายการคงอยู่ในเบราว์เซอร์เครื่องนี้จนกว่าจะล้างข้อมูล ไม่มีการส่ง LINE</p><p>ชื่อผู้ใช้เริ่มต้น admin หรือ teacher รหัสผ่าน demo เฉพาะในหน้าทดลอง</p><a class="button button-primary" target="_blank" rel="noopener" href="' . esc_url($url) . '">เปิดระบบทดลอง</a></div>';
    });
});
add_action('wp_ajax_k2_personnel_preview', function () {
    if (!current_user_can('manage_options')) wp_die('ไม่มีสิทธิ์', '', array('response'=>403));
    nocache_headers();
    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Security-Policy: default-src \'none\'; script-src \'unsafe-inline\'; style-src \'unsafe-inline\'; img-src data:; font-src data:; form-action \'none\'; frame-ancestors \'none\'');
    require __DIR__ . '/preview.php';
    exit;
});

const K2_DEMO_REPO = 'zxcasd121-design/k2-personnel-demo';
const K2_DEMO_ASSET = 'k2-personnel-demo.zip';

function k2_demo_release() {
    $response = wp_safe_remote_get('https://api.github.com/repos/' . K2_DEMO_REPO . '/releases/latest', array(
        'timeout' => 10, 'redirection' => 0, 'limit_response_size' => 262144,
        'headers' => array('Accept' => 'application/vnd.github+json', 'User-Agent' => 'K2-WordPress-Updater')
    ));
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return false;
    $data = json_decode(wp_remote_retrieve_body($response), true);
    return k2_demo_parse_release($data);
}

function k2_demo_parse_release($data) {
    if (!is_array($data) || !empty($data['draft']) || !empty($data['prerelease'])) return false;
    $tag = $data['tag_name'] ?? '';
    if (!is_string($tag) || !preg_match('/^v([0-9]+\.[0-9]+\.[0-9]+)$/D', $tag, $match)) return false;
    $base = 'https://github.com/' . K2_DEMO_REPO . '/releases/';
    $url = $base . 'download/' . $tag . '/' . K2_DEMO_ASSET;
    foreach (($data['assets'] ?? array()) as $asset) {
        if (($asset['browser_download_url'] ?? '') !== $url) continue;
        if (!preg_match('/^sha256:([a-f0-9]{64})$/D', $asset['digest'] ?? '', $sha)) continue;
        return array('slug'=>'k2-personnel-demo', 'version'=>$match[1], 'url'=>$base.'tag/'.$tag,
            'package'=>$url, 'sha256'=>$sha[1]);
    }
    return false;
}

add_filter('update_plugins_github.com', function ($update, $plugin, $file) {
    if ($file !== plugin_basename(__FILE__)) return $update;
    $release = k2_demo_release();
    if (!$release) return false;
    unset($release['sha256']);
    return $release;
}, 10, 3);

add_filter('upgrader_pre_download', function ($reply, $url, $upgrader, $extra = array()) {
    $prefix = 'https://github.com/' . K2_DEMO_REPO . '/releases/download/';
    if (($extra['plugin'] ?? '') !== plugin_basename(__FILE__) && strpos($url, $prefix) !== 0) return $reply;
    $release = k2_demo_release();
    if (!$release || $release['package'] !== $url) {
        return new WP_Error('k2_release', 'ยืนยันรุ่นบน GitHub ไม่ได้ กรุณาตรวจสอบการอัปเดตอีกครั้ง');
    }
    $path = download_url($url, 90);
    if (is_wp_error($path)) return $path;
    if (!hash_equals($release['sha256'], hash_file('sha256', $path))) {
        wp_delete_file($path);
        return new WP_Error('k2_checksum', 'ไฟล์ไม่ตรงกับค่า SHA-256 บน GitHub จึงยกเลิกการอัปเดต');
    }
    return $path;
}, 10, 4);
