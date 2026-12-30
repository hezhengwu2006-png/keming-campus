<?php
/** 比赛演示启动器。只监听本机，网页和运行时均以当前解压目录为准。 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__);
$extensions=(string)ini_get('extension_dir');
chdir($root);
$check = in_array('--check', $argv, true);
$browser = !$check && !in_array('--no-browser', $argv, true);
function fail_start($message)
{
    fwrite(STDERR, "\n启动失败  " . $message . "\n");
    exit(1);
}
function launch_browser($port)
{
    // 只使用本机端口号构造地址，不接收 URL 参数。
    $task = @popen('start "" "http://127.0.0.1:' . (int) $port . '/"', 'r');
    if (is_resource($task)) pclose($task);
}
function keming_ready($port, $path, $post = null)
{
    static $cookie = '';
    $http = array('timeout'=>5, 'follow_location'=>0, 'ignore_errors'=>true);
    // 首页和工作台都可能启动会话。整个自检流程都沿用同一会话，避免中间的 GET 替换预览令牌。
    $headers = $cookie !== '' ? array('Cookie: ' . $cookie) : array();
    if (is_array($post)) {
        $http['method'] = 'POST';
        $http['content'] = http_build_query($post);
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    if ($headers) $http['header'] = $headers;
    $options = stream_context_create(array('http'=>$http));
    $result = @file_get_contents('http://127.0.0.1:' . (int) $port . $path, false, $options);
    if (!$result || empty($http_response_header) || strpos($http_response_header[0], ' 200 ') === false ||
        !in_array('X-Keming-Edition: 4', $http_response_header, true) ||
        !in_array('X-Keming-Instance: ' . substr(hash('sha256', dirname(__DIR__)), 0, 16), $http_response_header, true)) {
        return false;
    }
    foreach ($http_response_header as $line) {
        if (preg_match('/^Set-Cookie:\s*(KM[a-f0-9]+=[^;]+)/i', $line, $match)) $cookie = $match[1];
    }
    return $result;
}
foreach (array('gd', 'mbstring', 'fileinfo') as $extension) {
    if (!extension_loaded($extension)) fail_start('缺少 PHP 扩展 ' . $extension . '，请完整解压后运行。');
}
if (!function_exists('imagettftext') || !function_exists('imagegif') || !function_exists('imagejpeg')) {
    fail_start('当前 GD 缺少中文、GIF 或 JPEG 支持。');
}
require_once $root . '/lib.php';
if (!font_path('display') || !font_path('regular')) fail_start('请保留 fonts 文件夹并检查字体。');
foreach (array('data', 'uploads', 'uploads/verify') as $folder) {
    if (!is_dir($folder) && !@mkdir($folder, 0755, true)) fail_start('无法创建 ' . $folder . '，请把项目解压到可写文件夹。');
    if (!is_writable($folder)) fail_start($folder . ' 目录不可写，请换到自己的桌面或文档目录。');
}
$identity = substr(hash('sha256', $root), 0, 16);
$working = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'keming-v3-' . $identity;
if (!is_dir($working) && !@mkdir($working, 0700, true)) fail_start('无法创建临时目录。');
$marker = $working . '/port.txt';
$lock = fopen($working . '/server.lock', 'c+');
if (!$lock) fail_start('无法创建运行状态文件。');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    // Windows 排他锁会禁止其他进程读取文件，端口号单独保存。
    for ($attempt = 0; $attempt < 15; $attempt++) {
        $existing = (int) @file_get_contents($marker);
        if ($existing >= 8903 && $existing <= 8923 && keming_ready($existing, '/assets/icon.png')) {
            echo "决赛版 4.2 正在运行  http://127.0.0.1:$existing/\n";
            if ($browser) launch_browser($existing);
            exit(0);
        }
        usleep(120000);
    }
    fail_start('本目录的服务正在启动，请稍后重试。');
}
$port = 0;
for ($test = 8903; $test <= 8923; $test++) {
    $socket = @stream_socket_server('tcp://127.0.0.1:' . $test, $code, $error);
    if ($socket) {
        fclose($socket);
        $port = $test;
        break;
    }
}
if (!$port) fail_start('8903 至 8923 端口均已占用。');
if (file_put_contents($marker, (string) $port) === false) fail_start('无法保存本机端口。');
$temporaryPass = '';
if (!is_file($root . '/data/local_admin.php') && !getenv('KEMING_ADMIN_PASSWORD')) {
    $temporaryPass = strtoupper(bin2hex(random_bytes(5)));
    putenv('KEMING_ADMIN_PASSWORD=' . $temporaryPass);
}
putenv('KEMING_INSTANCE_ID=' . $identity);
$server = array(PHP_BINARY, '-n', '-d', 'extension_dir='.$extensions,
    '-d','extension=gd','-d','extension=mbstring','-d','extension=fileinfo',
    '-d','date.timezone=Asia/Shanghai','-d','display_errors=0','-d','log_errors=1',
    '-d','memory_limit=256M','-d','session.name=KM' . $identity . bin2hex(random_bytes(3)),
    '-d','session.cookie_httponly=1','-d','session.cookie_samesite=Lax','-d','session.use_strict_mode=1',
    '-S','127.0.0.1:' . $port,'-t','.','router.php');
$null = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
$proc = proc_open($server, array(0=>array('pipe','r'), 1=>array('file',$null,'w'), 2=>array('file',$null,'w')),
                   $pipes, $root, null, array('bypass_shell'=>true));
if (!is_resource($proc)) fail_start('PHP 服务未启动。');
register_shutdown_function(function () use ($proc,$pipes,$lock,$marker) {
    if (is_resource($proc)) {
        if (proc_get_status($proc)['running']) proc_terminate($proc);
        if (is_resource($pipes[0])) fclose($pipes[0]);
        proc_close($proc);
    }
    if (is_file($marker)) @unlink($marker);
    flock($lock, LOCK_UN);
    fclose($lock);
});
$ready = false;
for ($i = 0; $i < 32; $i++) {
    if (!proc_get_status($proc)['running']) break;
    usleep(95000);
    $page = keming_ready($port, '/index.php');
    if ($page !== false && strpos($page, 'id="makeForm"') !== false) {
        $ready = true;
        break;
    }
}
if (!$ready) fail_start('未能打开工作台。请检查 ' . $working . '/php.log');
if (!preg_match('/name="preview_token" value="([0-9a-f]{48})"/', $page, $match)) fail_start('无法初始化预览。');
if (strpos((string) keming_ready($port, '/'), 'id="homeShow"') === false) fail_start('无法加载首页，请检查 home.php。');
$preview = keming_ready($port, '/preview.php', array('preview_token'=>$match[1], 'theme'=>'teal','design'=>'sound'));
if (!$preview || !@getimagesizefromstring($preview)) fail_start('无法验证会话或双面预览。请检查 ' . $working . '/php.log');
if ($check) {
    foreach (array('/stage.php'=>'开启局域网展示.bat','/concert.php'=>'skyData','/paper.php'=>'kmPaper','/exchange.php'=>'exchangeData',
        '/lab.php'=>'assets/lab.js','/batch.php'=>'batchStudio','/assets/batch-files.js'=>'KmBatchFiles',
        '/home.php'=>'id="homeShow"', '/assets/home.js'=>'homeShow', '/assets/home.css'=>'.ts-library',
        '/assets/home-font.css'=>'@font-face',
        '/index.php'=>'id="compareDialog"', '/assets/worktop.js'=>'useDesign',
        '/assets/create.css'=>'.ts-worktop', '/assets/campus.css'=>'--campus-font',
        '/assets/font.css'=>'@font-face', '/gallery.php'=>'id="galleryFaces"', '/assets/gallery.js'=>'setCover') as $url=>$needle) {
        $response=keming_ready($port,$url);
        if (!$response || strpos($response, $needle) === false) fail_start($url.' 未能通过自检。');
    }
    $png = keming_ready($port, '/captcha.php');
    if (!$png || !@getimagesizefromstring($png)) fail_start('验证码绘制失败。');
    echo "OK  KeMing V4.2 / PHP " . PHP_VERSION . " / GD / 字体 / 首页 / 工作台与样式对比 / 双面画廊 / 会话与双面预览 / 验证码 / $port\n";
    exit(0);
}
echo "\n    刻名   |   星际校园 4.2\n\n";
echo "首页      http://127.0.0.1:$port/\n";
echo "工作台    http://127.0.0.1:$port/index.php\n";
echo "实验室    http://127.0.0.1:$port/lab.php\n";
echo "全班制卡  http://127.0.0.1:$port/batch.php\n";
echo "画廊      http://127.0.0.1:$port/gallery.php?view=samples\n";
echo "星图      http://127.0.0.1:$port/concert.php\n";
echo "听谱      http://127.0.0.1:$port/paper.php\n";
echo "后台      http://127.0.0.1:$port/admin_orders.php\n";
if ($temporaryPass !== '') {
    echo "本次管理口令    $temporaryPass\n";
} else {
    echo "管理口令沿用本机设置。\n";
}
echo "\n当前使用本机演示模式，模拟支付不会扣款。\n";
echo "使用期间请保留此窗口。演示结束后回到这里按回车键停止服务。\n";
if ($browser) launch_browser($port);
fgets(STDIN);
