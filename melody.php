<?php
/** 姓名与五声音阶。浏览器端的同一算法见 assets/melody.js。 */
const KM_VOICES = array('piano'=>'钢琴', 'chime'=>'风铃', 'pluck'=>'拨弦');
const KM_DEFAULT_MUSIC = 'auto.piano.96';

function km_music($setting)
{
    return is_string($setting) && preg_match('/^(?:auto|[1-8]{8})\.(?:piano|chime|pluck)\.(?:76|96|120)$/D', $setting)
        ? $setting : KM_DEFAULT_MUSIC;
}

/** 将 UTF-8 字节均匀分散，再以短距离行进和主音收尾生成两小节。 */
function km_notes($name)
{
    $seed = 1729;
    $name = trim($name);
    for ($i = 0; $i < strlen($name); $i++) {
        $seed = ($seed * 131 + ord($name[$i])) % 2147483647;
    }
    $next = static function ($n) use (&$seed) {
        $seed = ($seed * 48271 + 1) % 2147483647;
        return $seed % $n;
    };
    $notes = array(array(1, 3, 4, 6)[$next(4)]);
    for ($i = 1; $i < 7; $i++) {
        $last = $notes[$i - 1];
        $jump = array(-3, -2, -1, -1, 1, 1, 2, 3)[$next(8)];
        $v = $last + $jump;
        if ($v < 1 || $v > 8) $v = $last - $jump;
        if ($i === 4) $v = array(2, 4, 5, 7)[$next(4)];
        $notes[] = $v;
    }
    $notes[] = $notes[6] >= 4 ? 6 : 1;
    return implode('', $notes);
}

/** 自动旋律会跟随姓名改变。自选音符、音色和速度均会随作品保存。 */
function km_score($data)
{
    list($notes, $voice, $tempo) = explode('.', km_music($data['music'] ?? ''));
    return array('notes'=>$notes === 'auto' ? km_notes($data['name']) : $notes,
        'voice'=>$voice, 'tempo'=>(int) $tempo);
}

function km_score_text($data)
{
    $score = km_score($data);
    return $score['notes'] . '.' . $score['voice'] . '.' . $score['tempo'];
}

function km_js_data($value)
{
    return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
}
