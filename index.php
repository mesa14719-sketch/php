<?php
// ============================================================
// 🤖 بوت استضافة PHP — نسخة كاملة تدعم ZIP + استخراج ذكي للتوكن
// ============================================================

$BOT_TOKEN  = "8626171336:AAFHQyEUO3xjRTZGm4JFK3xsDhNb6jj4FUA";
$ADMIN_ID   = 7757241009;
$BASE_URL   = "https://php-flni.onrender.com";
$UPLOAD_DIR = "bots/";
$MAX_ZIP_SIZE_MB = 20;

if (!is_dir($UPLOAD_DIR)) mkdir($UPLOAD_DIR, 0777, true);

// ============================================================
// 📦 دوال مساعدة
// ============================================================

function bot_api($method, $data = [], $token = null) {
    global $BOT_TOKEN;
    $token = $token ?? $BOT_TOKEN;
    $url = "https://api.telegram.org/bot{$token}/{$method}";
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}

function send_message($chat_id, $text, $reply_markup = null) {
    $data = ['chat_id' => $chat_id, 'text' => $text, 'parse_mode' => 'Markdown'];
    if ($reply_markup) $data['reply_markup'] = json_encode($reply_markup);
    return bot_api('sendMessage', $data);
}

function edit_message($chat_id, $message_id, $text, $reply_markup = null) {
    $data = ['chat_id' => $chat_id, 'message_id' => $message_id, 'text' => $text, 'parse_mode' => 'Markdown'];
    if ($reply_markup) $data['reply_markup'] = json_encode($reply_markup);
    return bot_api('editMessageText', $data);
}

function answer_callback($callback_id, $text, $show_alert = false) {
    return bot_api('answerCallbackQuery', ['callback_query_id' => $callback_id, 'text' => $text, 'show_alert' => $show_alert]);
}

/**
 * استخراج التوكن من أي ملف (bot.php أو config.json)
 */
function extract_token($content) {
    if (preg_match('/\b(\d{6,12}:[A-Za-z0-9_-]{20,})\b/', $content, $m)) return $m[1];
    return null;
}

/**
 * استخراج التوكن من مجلد كامل (يفحص كل الملفات)
 */
function extract_token_from_folder($folder) {
    $token = null;
    $config_path = $folder . '/config.json';
    if (file_exists($config_path)) {
        $cfg = json_decode(file_get_contents($config_path), true);
        if (!empty($cfg['token'])) return $cfg['token'];
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($it as $file) {
        if ($file->isFile() && in_array($file->getExtension(), ['php', 'json'])) {
            $t = extract_token(file_get_contents($file->getPathname()));
            if ($t) { $token = $t; break; }
        }
    }
    return $token;
}

function set_webhook($token, $url) {
    $r = bot_api('setWebhook', ['url' => $url, 'drop_pending_updates' => true], $token);
    return $r && $r['ok'];
}

function delete_webhook($token) {
    $r = bot_api('deleteWebhook', [], $token);
    return $r && $r['ok'];
}

function get_bot_url($folder_name) {
    global $BASE_URL, $UPLOAD_DIR;
    return rtrim($BASE_URL, '/') . '/' . rtrim($UPLOAD_DIR, '/') . '/' . $folder_name . '/bot.php';
}

function is_admin($user_id) { global $ADMIN_ID; return $user_id == $ADMIN_ID; }

function inline_keyboard($buttons) { return ['inline_keyboard' => $buttons]; }

function download_tg_file($file_id) {
    global $BOT_TOKEN;
    $info = bot_api('getFile', ['file_id' => $file_id]);
    if (!$info || !$info['ok']) return [false, "فشل تحميل الملف"];
    $file_path = $info['result']['file_path'] ?? '';
    if (!$file_path) return [false, "لا مسار للملف"];
    $url = "https://api.telegram.org/file/bot{$BOT_TOKEN}/{$file_path}";
    $content = @file_get_contents($url);
    if ($content === false) return [false, "فشل قراءة الملف"];
    return [true, $content];
}

function safe_extract_zip($zip_path, $dest_dir) {
    $ALLOWED = ['php','html','htm','css','js','json','txt','md','xml','svg','png','jpg','jpeg','gif','ico','htaccess'];
    if (!class_exists('ZipArchive')) return [false, "ZipArchive غير مفعّلة"];
    $zip = new ZipArchive();
    if ($zip->open($zip_path) !== true) return [false, "فشل فتح ZIP"];
    $dest_real = realpath($dest_dir);
    if (!$dest_real) { $zip->close(); return [false, "مجلد غير صالح"]; }
    $extracted = 0; $skipped = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = $zip->getNameIndex($i);
        if (strpos($entry, '__MACOSX') === 0) continue;
        if (basename($entry) === '.DS_Store') continue;
        if (substr($entry, -1) === '/') continue;
        $entry_clean = str_replace('\\', '/', $entry);
        if (strpos($entry_clean, '..') !== false || substr($entry_clean, 0, 1) === '/') { $skipped++; continue; }
        $ext = strtolower(pathinfo($entry_clean, PATHINFO_EXTENSION));
        if ($ext !== '' && !in_array($ext, $ALLOWED)) { $skipped++; continue; }
        $target = $dest_real . '/' . $entry_clean;
        $target_dir = dirname($target);
        if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);
        $target_real = realpath($target_dir);
        if ($target_real === false || strpos($target_real, $dest_real) !== 0) { $skipped++; continue; }
        $data = $zip->getFromIndex($i);
        if ($data === false) { $skipped++; continue; }
        file_put_contents($target, $data);
        $extracted++;
    }
    $zip->close();
    return [true, "استُخرج {$extracted} ملف، تُخطي {$skipped}"];
}

function rrmdir($dir) {
    if (!is_dir($dir)) return;
    foreach (scandir($dir) as $item) {
        if ($item == '.' || $item == '..') continue;
        $p = $dir . '/' . $item;
        if (is_dir($p)) rrmdir($p);
        else @unlink($p);
    }
    @rmdir($dir);
}

/**
 * البحث عن bot.php داخل مجلد (بشكل متداخل)
 */
function find_bot_php($folder) {
    if (file_exists($folder . '/bot.php')) return $folder . '/bot.php';
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($it as $f) {
        if ($f->isFile() && strtolower($f->getFilename()) === 'bot.php') return $f->getPathname();
    }
    return null;
}

function get_bots_list() {
    global $UPLOAD_DIR;
    $bots = [];
    if (is_dir($UPLOAD_DIR)) {
        foreach (scandir($UPLOAD_DIR) as $folder) {
            if ($folder == '.' || $folder == '..') continue;
            $folder_path = $UPLOAD_DIR . '/' . $folder;
            if (!is_dir($folder_path)) continue;
            $bot_php = find_bot_php($folder_path);
            if (!$bot_php) continue;
            $bots[] = [
                'id'    => $folder,
                'url'   => get_bot_url($folder),
                'token' => extract_token_from_folder($folder_path),
                'file'  => $bot_php,
                'time'  => filemtime($bot_php)
            ];
        }
    }
    return $bots;
}

// ============================================================
// 📥 معالج التحديثات
// ============================================================
$update = json_decode(file_get_contents('php://input'), true);
if (!$update) { echo "✅ بوت PHP يعمل!"; exit; }

$message  = $update['message'] ?? null;
$callback = $update['callback_query'] ?? null;

if ($message) {
    $chat_id    = $message['chat']['id'];
    $user_id    = $message['from']['id'];
    $text       = $message['text'] ?? '';
    $document   = $message['document'] ?? null;
    $first_name = $message['from']['first_name'] ?? 'مستخدم';

    if ($text == '/start') {
        $kb = [
            [['text' => '📤 رفع بوت', 'callback_data' => 'upload']],
            [['text' => '📋 بوتاتي', 'callback_data' => 'my_bots']],
            [['text' => 'ℹ️ تعليمات', 'callback_data' => 'help']]
        ];
        if (is_admin($user_id)) $kb[] = [['text' => '⚙️ لوحة التحكم', 'callback_data' => 'admin']];
        send_message($chat_id, "🤖 **بوت استضافة PHP**\nأهلاً $first_name!\nأرسل `.php` أو `.zip`.", inline_keyboard($kb));
        exit;
    }

    if ($text == '/help') {
        send_message($chat_id, "📖 أرسل `.php` أو `.zip`.\nيُستخرج تلقائياً ويُشغّل.");
        exit;
    }

    if ($document) {
        $file_name = $document['file_name'] ?? '';
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        if ($ext === 'zip') {
            global $MAX_ZIP_SIZE_MB;
            $size_mb = ($document['file_size'] ?? 0) / (1024 * 1024);
            if ($size_mb > $MAX_ZIP_SIZE_MB) { send_message($chat_id, "❌ الحجم أكبر من {$MAX_ZIP_SIZE_MB}MB"); exit; }

            [$ok, $content] = download_tg_file($document['file_id']);
            if (!$ok) { send_message($chat_id, "❌ {$content}"); exit; }

            $folder_name = 'bot_' . time() . '_' . bin2hex(random_bytes(4));
            $folder_path = $UPLOAD_DIR . '/' . $folder_name;
            mkdir($folder_path, 0777, true);
            $tmp_zip = $folder_path . '/_upload.zip';
            file_put_contents($tmp_zip, $content);
            [$ok2, $msg2] = safe_extract_zip($tmp_zip, $folder_path);
            @unlink($tmp_zip);

            if (!$ok2) { rrmdir($folder_path); send_message($chat_id, "❌ {$msg2}"); exit; }

            $bot_php = find_bot_php($folder_path);
            if (!$bot_php) {
                rrmdir($folder_path);
                send_message($chat_id, "⚠️ لم يُعثر على `bot.php` داخل ZIP.\n\nيجب أن يحتوي المشروع على `bot.php`.");
                exit;
            }

            $token = extract_token_from_folder($folder_path);
            $bot_url = get_bot_url($folder_name);

            // ⚡ محاولة تشغيل تلقائي إذا وُجد توكن
            $auto_started = false;
            if ($token) {
                if (set_webhook($token, $bot_url)) $auto_started = true;
            }

            $msg  = "✅ **تم رفع ZIP!**\n";
            $msg .= "📁 `{$folder_name}`\n";
            $msg .= "📄 {$msg2}\n";
            $msg .= "🔗 `{$bot_url}`\n";
            $msg .= $token ? "🆔 التوكن: `" . substr($token, 0, 15) . "...`\n" : "⚠️ **لم يُعثر على توكن!**\n";
            $msg .= $auto_started ? "⚡ **تم التشغيل التلقائي ✅**\n" : "🔴 يحتاج تشغيل يدوي\n";
            $msg .= "\n⚠️ تأكد أن `config.json` بجانب `bot.php` إن كان البوت يحتاجه.";

            send_message($chat_id, $msg, inline_keyboard([
                [['text' => '▶️ تشغيل', 'callback_data' => "start_{$folder_name}"]],
                [['text' => '⏹ إيقاف', 'callback_data' => "stop_{$folder_name}"]],
                [['text' => '🗑 حذف', 'callback_data' => "delete_{$folder_name}"]],
                [['text' => '🔙 رجوع', 'callback_data' => 'back']]
            ]));
            exit;
        }

        if ($ext === 'php') {
            [$ok, $content] = download_tg_file($document['file_id']);
            if (!$ok) { send_message($chat_id, "❌ {$content}"); exit; }

            $folder_name = 'bot_' . time() . '_' . bin2hex(random_bytes(4));
            $folder_path = $UPLOAD_DIR . '/' . $folder_name;
            mkdir($folder_path, 0777, true);
            file_put_contents($folder_path . '/bot.php', $content);

            $token = extract_token($content);
            $bot_url = get_bot_url($folder_name);

            $auto_started = false;
            if ($token && set_webhook($token, $bot_url)) $auto_started = true;

            $msg  = "✅ **تم رفع البوت!**\n";
            $msg .= "📁 `{$folder_name}`\n🔗 `{$bot_url}`\n";
            $msg .= $token ? "🆔 التوكن: `" . substr($token, 0, 15) . "...`\n" : "⚠️ لا توكن\n";
            $msg .= $auto_started ? "⚡ **تم التشغيل التلقائي ✅**\n" : "🔴 يحتاج تشغيل يدوي\n";

            send_message($chat_id, $msg, inline_keyboard([
                [['text' => '▶️ تشغيل', 'callback_data' => "start_{$folder_name}"]],
                [['text' => '⏹ إيقاف', 'callback_data' => "stop_{$folder_name}"]],
                [['text' => '🗑 حذف', 'callback_data' => "delete_{$folder_name}"]],
                [['text' => '🔙 رجوع', 'callback_data' => 'back']]
            ]));
            exit;
        }

        send_message($chat_id, "⚠️ الامتداد `{$ext}` غير مدعوم. أرسل `.php` أو `.zip` فقط.");
        exit;
    }
}

// ===== معالج الأزرار =====
if ($callback) {
    $chat_id     = $callback['message']['chat']['id'];
    $message_id  = $callback['message']['message_id'];
    $data        = $callback['data'];
    $user_id     = $callback['from']['id'];
    $callback_id = $callback['id'];

    if ($data == 'back') {
        $kb = [
            [['text' => '📤 رفع بوت', 'callback_data' => 'upload']],
            [['text' => '📋 بوتاتي', 'callback_data' => 'my_bots']],
            [['text' => 'ℹ️ تعليمات', 'callback_data' => 'help']]
        ];
        if (is_admin($user_id)) $kb[] = [['text' => '⚙️ لوحة التحكم', 'callback_data' => 'admin']];
        edit_message($chat_id, $message_id, "🤖 **بوت استضافة PHP**\nاختر:", inline_keyboard($kb));
        exit;
    }

    if ($data == 'upload') {
        edit_message($chat_id, $message_id, "📤 أرسل `.php` أو `.zip`.", inline_keyboard([[['text' => '🔙 رجوع', 'callback_data' => 'back']]]));
        exit;
    }

    if ($data == 'my_bots') {
        $bots = get_bots_list();
        if (empty($bots)) {
            edit_message($chat_id, $message_id, "📭 لا بوتات.", inline_keyboard([
                [['text' => '📤 رفع', 'callback_data' => 'upload']],
                [['text' => '🔙 رجوع', 'callback_data' => 'back']]
            ]));
            exit;
        }
        $text = "📋 **بوتاتك:**\n\n";
        foreach ($bots as $bot) {
            $status = '⚠️ بدون توكن';
            if ($bot['token']) {
                $info = bot_api('getWebhookInfo', [], $bot['token']);
                $status = ($info && $info['ok'] && ($info['result']['url'] ?? '') == $bot['url']) ? '🟢 يعمل' : '🔴 متوقف';
            }
            $text .= "📁 `{$bot['id']}` — {$status}\n🔗 `{$bot['url']}`\n\n";
        }
        $kb = [];
        foreach ($bots as $bot) $kb[] = [['text' => "📁 {$bot['id']}", 'callback_data' => "detail_{$bot['id']}"]];
        $kb[] = [['text' => '🔙 رجوع', 'callback_data' => 'back']];
        edit_message($chat_id, $message_id, $text, inline_keyboard($kb));
        exit;
    }

    if ($data == 'help') {
        edit_message($chat_id, $message_id, "📖 أرسل `.php` أو `.zip`.\nيُشغّل تلقائياً بعد الرفع.", inline_keyboard([[['text' => '🔙 رجوع', 'callback_data' => 'back']]]));
        exit;
    }

    if ($data == 'admin' && is_admin($user_id)) {
        edit_message($chat_id, $message_id, "⚙️ لوحة التحكم", inline_keyboard([
            [['text' => '📊 الإحصائيات', 'callback_data' => 'stats']],
            [['text' => '🗑 مسح الكل', 'callback_data' => 'reset']],
            [['text' => '🔙 رجوع', 'callback_data' => 'back']]
        ]));
        exit;
    }

    if ($data == 'stats' && is_admin($user_id)) {
        $bots = get_bots_list();
        $total = count($bots); $running = 0;
        foreach ($bots as $b) {
            if ($b['token']) {
                $info = bot_api('getWebhookInfo', [], $b['token']);
                if ($info && $info['ok'] && ($info['result']['url'] ?? '') == $b['url']) $running++;
            }
        }
        edit_message($chat_id, $message_id, "📊 الكل: {$total}\n🟢 يعمل: {$running}\n🔴 متوقف: " . ($total - $running), inline_keyboard([[['text' => '🔙 رجوع', 'callback_data' => 'admin']]]));
        exit;
    }

    if ($data == 'reset' && is_admin($user_id)) {
        foreach (get_bots_list() as $b) rrmdir($UPLOAD_DIR . '/' . $b['id']);
        edit_message($chat_id, $message_id, "🗑 حُذف الكل.", inline_keyboard([[['text' => '🔙 رجوع', 'callback_data' => 'admin']]]));
        exit;
    }

    if (preg_match('/^(detail|start|stop|delete)_(bot_.+)$/', $data, $matches)) {
        $action = $matches[1]; $bot_id = $matches[2];
        $folder = $UPLOAD_DIR . '/' . $bot_id;
        $bot_url = get_bot_url($bot_id);

        if (!is_dir($folder)) { answer_callback($callback_id, "❌ غير موجود", true); exit; }
        $token = extract_token_from_folder($folder);

        if ($action == 'detail') {
            $status = '⚠️ بدون توكن';
            if ($token) {
                $info = bot_api('getWebhookInfo', [], $token);
                $status = ($info && $info['ok'] && ($info['result']['url'] ?? '') == $bot_url) ? '🟢 يعمل' : '🔴 متوقف';
            }
            edit_message($chat_id, $message_id, "📁 **{$bot_id}**\n🔗 `{$bot_url}`\n📊 {$status}", inline_keyboard([
                [['text' => '▶️ تشغيل', 'callback_data' => "start_{$bot_id}"]],
                [['text' => '⏹ إيقاف', 'callback_data' => "stop_{$bot_id}"]],
                [['text' => '🗑 حذف', 'callback_data' => "delete_{$bot_id}"]],
                [['text' => '🔙 رجوع', 'callback_data' => 'my_bots']]
            ]));
            exit;
        }
        if (!$token) { answer_callback($callback_id, "❌ لا توكن", true); exit; }

        if ($action == 'start') {
            if (set_webhook($token, $bot_url)) {
                answer_callback($callback_id, "✅ يعمل", true);
                edit_message($chat_id, $message_id, "✅ تم تشغيل `{$bot_id}`", inline_keyboard([[['text' => '🔙 رجوع', 'callback_data' => "detail_{$bot_id}"]]]));
            } else answer_callback($callback_id, "❌ فشل", true);
            exit;
        }
        if ($action == 'stop') {
            if (delete_webhook($token)) {
                answer_callback($callback_id, "⏹ متوقف", true);
                edit_message($chat_id, $message_id, "⏹ تم إيقاف `{$bot_id}`", inline_keyboard([[['text' => '🔙 رجوع', 'callback_data' => "detail_{$bot_id}"]]]));
            } else answer_callback($callback_id, "❌ فشل", true);
            exit;
        }
        if ($action == 'delete') {
            delete_webhook($token);
            rrmdir($folder);
            answer_callback($callback_id, "🗑 حُذف", true);
            edit_message($chat_id, $message_id, "🗑 تم حذف `{$bot_id}`", inline_keyboard([[['text' => '🔙 رجوع', 'callback_data' => 'my_bots']]]));
            exit;
        }
    }
    answer_callback($callback_id, "❌ غير معروف", true);
}
?>
<!DOCTYPE html>
<html><head><title>🤖 بوت PHP</title></head>
<body style="font-family:sans-serif;text-align:center;padding:50px;background:#0f0f1a;color:#fff;">
<h1>🤖 بوت استضافة PHP</h1>
<p style="color:#4caf50;">✅ يعمل</p>
</body></html>
