<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

date_default_timezone_set('Asia/Tokyo');

const CACHE_FILE = __DIR__ . '/market_cache_v13.json';

function getEffectiveJstInfo(): array {
    // 朝7:30を日付の切り替わり基準にする
    $shifted = time() - (7 * 3600 + 30 * 60);
    $wdList = ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'];
    return [
        'dateKey'   => date('Y-m-d', $shifted),
        'dotKey'    => date('Y.m.d', $shifted),
        'wdEn'      => $wdList[(int)date('w', $shifted)],
        'wdNum'     => (int)date('w', $shifted),
        'updatedAt' => date('Y-m-d H:i:s') . ' JST',
    ];
}

function seededIndex(string $seed, int $max): int {
    if ($max <= 1) return 0;
    $hash = crc32($seed);
    return (int)(abs($hash) % $max);
}

function httpGet(string $url, int $timeoutSec = 6): ?string {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_CONNECTTIMEOUT => $timeoutSec,
            CURLOPT_TIMEOUT        => $timeoutSec,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; ForceOfFinanceBot/1.0)',
            CURLOPT_HTTPHEADER     => ['Accept: application/json, application/xml, text/xml, */*'],
        ]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if (is_string($res) && $res !== '' && $code >= 200 && $code < 400) {
            return $res;
        }
    }

    $ctx = stream_context_create([
        'http' => [
            'method'  => 'GET',
            'timeout' => $timeoutSec,
            'header'  => "User-Agent: Mozilla/5.0 (compatible; ForceOfFinanceBot/1.0)\r\n",
        ],
    ]);
    $res = @file_get_contents($url, false, $ctx);
    return is_string($res) && $res !== '' ? $res : null;
}

function getDefaultMarketSlots(): array {
    return [
        'nk225'  => ['id' => 'nk225',  'label' => '日経平均',     'price' => 57240.0,    'pct' => -1.65, 'fmt' => 'jpNum',   'valText' => '57,240円',    'chgText' => '▼ -1.65%', 'dir' => 'down', 'source' => 'REF'],
        'topix'  => ['id' => 'topix',  'label' => 'TOPIX',        'price' => 3865.20,    'pct' => -0.65, 'fmt' => 'dec2',    'valText' => '3,865.20',    'chgText' => '▼ -0.65%', 'dir' => 'down', 'source' => 'REF'],
        'dji'    => ['id' => 'dji',    'label' => 'NYダウ',       'price' => 47714.0,    'pct' => -1.62, 'fmt' => 'usdNum',  'valText' => '$47,714',     'chgText' => '▼ -1.62%', 'dir' => 'down', 'source' => 'REF'],
        'sp500'  => ['id' => 'sp500',  'label' => 'S&P500',       'price' => 6893.46,    'pct' => -0.42, 'fmt' => 'dec2',    'valText' => '6,893.46',    'chgText' => '▼ -0.42%', 'dir' => 'down', 'source' => 'REF'],
        'ndx'    => ['id' => 'ndx',    'label' => 'ナスダック',   'price' => 23106.43,   'pct' => -0.58, 'fmt' => 'dec2',    'valText' => '23,106.43',   'chgText' => '▼ -0.58%', 'dir' => 'down', 'source' => 'REF'],
        'usdjpy' => ['id' => 'usdjpy', 'label' => 'ドル/円',      'price' => 161.78,     'pct' => 0.35,  'fmt' => 'jpyFx',   'valText' => '161.78円',    'chgText' => '▲ +0.35%', 'dir' => 'up',   'source' => 'REF'],
        'gold'   => ['id' => 'gold',   'label' => '金(GOLD)',     'price' => 3712.0,     'pct' => 0.48,  'fmt' => 'usdDec1', 'valText' => '$3,712.0',    'chgText' => '▲ +0.48%', 'dir' => 'up',   'source' => 'REF'],
        'wti'    => ['id' => 'wti',    'label' => '原油(WTI)',    'price' => 76.25,      'pct' => -0.85, 'fmt' => 'usdDec2', 'valText' => '$76.25',      'chgText' => '▼ -0.85%', 'dir' => 'down', 'source' => 'REF'],
        'us10y'  => ['id' => 'us10y',  'label' => '米10年金利',   'price' => 4.83,       'pct' => 0.04,  'fmt' => 'pct',     'valText' => '4.83%',       'chgText' => '▲ +0.04%', 'dir' => 'up',   'source' => 'REF'],
        'btc'    => ['id' => 'btc',    'label' => 'ビットコイン', 'price' => 13420000.0, 'pct' => -1.18, 'fmt' => 'jpyNum',  'valText' => '¥13,420,000', 'chgText' => '▼ -1.18%', 'dir' => 'down', 'source' => 'REF'],
    ];
}

function formatSlotValue(float $num, string $fmt): string {
    switch ($fmt) {
        case 'jpNum':
            return number_format((int)round($num)) . '円';
        case 'jpyNum':
            return '¥' . number_format((int)round($num));
        case 'jpyFx':
            return number_format($num, 2) . '円';
        case 'usdNum':
            return '$' . number_format((int)round($num));
        case 'usdDec1':
            return '$' . number_format($num, 1);
        case 'usdDec2':
            return '$' . number_format($num, 2);
        case 'pct':
            return number_format($num, 2) . '%';
        default:
            return number_format($num, 2);
    }
}

function applyQuoteToSlot(array &$slot, float $price, ?float $pct, string $source): void {
    if ($price <= 0) return;
    $slot['price'] = $price;
    $slot['valText'] = formatSlotValue($price, $slot['fmt']);
    $slot['source'] = $source;
    if ($pct !== null && is_finite($pct)) {
        $slot['pct'] = round($pct, 2);
        $sign = $pct > 0 ? '+' : '';
        $arrow = $pct >= 0 ? '▲' : '▼';
        $slot['chgText'] = sprintf('%s %s%.2f%%', $arrow, $sign, $pct);
        $slot['dir'] = $pct > 0.01 ? 'up' : ($pct < -0.01 ? 'down' : 'flat');
    } else {
        $slot['pct'] = null;
        $slot['chgText'] = 'LIVE';
        $slot['dir'] = 'flat';
    }
}

function fetchYahooSymbol(string $symbol): ?array {
    $url = 'https://query1.finance.yahoo.com/v8/finance/chart/' . rawurlencode($symbol) . '?range=5d&interval=1d';
    $raw = httpGet($url, 5);
    if ($raw === null) return null;
    $json = json_decode($raw, true);
    $meta = $json['chart']['result'][0]['meta'] ?? null;
    if (!is_array($meta)) return null;

    $price = isset($meta['regularMarketPrice']) ? (float)$meta['regularMarketPrice'] : 0.0;
    $prev  = isset($meta['chartPreviousClose']) ? (float)$meta['chartPreviousClose'] : (isset($meta['previousClose']) ? (float)$meta['previousClose'] : 0.0);
    if ($price <= 0) return null;

    $pct = null;
    if ($prev > 0) {
        $pct = (($price - $prev) / $prev) * 100.0;
    }
    return ['price' => $price, 'pct' => $pct];
}

function fetchMarketData(?array $prevSlots): array {
    $slots = getDefaultMarketSlots();
    if (is_array($prevSlots)) {
        foreach ($slots as $id => $def) {
            if (isset($prevSlots[$id]) && is_array($prevSlots[$id])) {
                $slots[$id] = array_merge($def, $prevSlots[$id]);
            }
        }
    }

    $yahooSymbols = [
        'nk225'  => '^N225',
        'topix'  => '^TOPX',
        'dji'    => '^DJI',
        'sp500'  => '^GSPC',
        'ndx'    => '^IXIC',
        'usdjpy' => 'USDJPY=X',
        'gold'   => 'GC=F',
        'wti'    => 'CL=F',
        'us10y'  => '^TNX',
        'btc'    => 'BTC-JPY',
    ];

    $liveCount = 0;
    foreach ($yahooSymbols as $id => $sym) {
        $q = fetchYahooSymbol($sym);
        if ($q !== null) {
            applyQuoteToSlot($slots[$id], $q['price'], $q['pct'], 'Yahoo Finance');
            $liveCount++;
        }
    }

    if ($slots['usdjpy']['source'] !== 'Yahoo Finance') {
        $fxRaw = httpGet('https://open.er-api.com/v6/latest/USD', 5);
        if ($fxRaw !== null) {
            $fxJson = json_decode($fxRaw, true);
            $rate = isset($fxJson['rates']['JPY']) ? (float)$fxJson['rates']['JPY'] : 0.0;
            if ($rate > 0) {
                applyQuoteToSlot($slots['usdjpy'], $rate, null, 'ExchangeRate-API');
                $liveCount++;
            }
        }
    }

    if ($slots['btc']['source'] !== 'Yahoo Finance') {
        $btcRaw = httpGet('https://api.coingecko.com/api/v3/simple/price?ids=bitcoin&vs_currencies=jpy&include_24hr_change=true', 5);
        if ($btcRaw !== null) {
            $btcJson = json_decode($btcRaw, true);
            $btcJpy = isset($btcJson['bitcoin']['jpy']) ? (float)$btcJson['bitcoin']['jpy'] : 0.0;
            $btcChg = isset($btcJson['bitcoin']['jpy_24h_change']) ? (float)$btcJson['bitcoin']['jpy_24h_change'] : null;
            if ($btcJpy > 0) {
                applyQuoteToSlot($slots['btc'], $btcJpy, $btcChg, 'CoinGecko');
                $liveCount++;
            }
        }
    }

    return [
        'slots'     => $slots,
        'liveCount' => $liveCount,
    ];
}

function cleanNewsHeadline(string $title): string {
    $t = html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace('/\s*[-｜|]\s*(NHKニュース|Yahoo!ニュース|ロイター|ブルームバーグ|日本経済新聞|時事通信|共同通信).*$/u', '', $t) ?? $t;
    $t = preg_replace('/\s+/u', ' ', trim($t)) ?? trim($t);
    return $t;
}

function fetchEconomicNews(array $eff): array {
    $feeds = [
        ['url' => 'https://www3.nhk.or.jp/rss/news/cat5.xml', 'source' => 'NHK経済'],
        ['url' => 'https://news.yahoo.co.jp/rss/topics/business.xml', 'source' => 'Yahoo経済'],
    ];

    $collected = [];
    $seen = [];

    foreach ($feeds as $feed) {
        $xmlStr = httpGet($feed['url'], 5);
        if ($xmlStr === null) continue;
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlStr);
        if ($xml === false) continue;

        $items = $xml->channel->item ?? [];
        foreach ($items as $item) {
            $rawTitle = (string)($item->title ?? '');
            $title = cleanNewsHeadline($rawTitle);
            if ($title === '' || mb_strlen($title) < 8) continue;
            if (isset($seen[$title])) continue;
            $seen[$title] = true;

            $collected[] = [
                'title'  => $title,
                'source' => $feed['source'],
            ];
            if (count($collected) >= 6) break;
        }
        if (count($collected) >= 6) break;
    }

    if (count($collected) > 0) {
        return array_slice($collected, 0, 4);
    }

    $pool = [
        ['title' => '米金利高止まりと為替の161円台後半での攻防を受け日米株が調整', 'source' => '観測ログ'],
        ['title' => '日銀金融政策会合とFOMCの政策金利見通しを巡る市場の思惑が交錯', 'source' => '観測ログ'],
        ['title' => '半導体・AI関連の利益確定売りとディフェンシブ銘柄への資金シフト', 'source' => '観測ログ'],
        ['title' => '米雇用統計や物価指標の動向を睨み、外為・債券・暗号資産が神経戦', 'source' => '観測ログ'],
    ];
    $offset = seededIndex('news-fallback|' . $eff['dateKey'], count($pool));
    $out = [];
    for ($i = 0; $i < 4; $i++) {
        $out[] = $pool[($offset + $i) % count($pool)];
    }
    return $out;
}

function detectMarketTheme(array $slots, array $newsList, string $dateKey): array {
    $joined = implode(' ', array_column($newsList, 'title'));

    if (preg_match('/日銀|利上げ|利下げ|FRB|FOMC|金利|国債|金融政策|インフレ|物価/u', $joined)) {
        return [
            'code'  => 'policy',
            'lead'  => '中央銀行の金融政策と長期金利の重力が、銀河全体の航路を大きく揺さぶり始めている。市場の視線は政策当局のわずかなニュアンスや債券市場の鼓動に吸い寄せられ、強気と警戒が紙一重で交錯している。',
            'focus' => '金融政策と金利水準の行方',
        ];
    }
    if (preg_match('/円安|円高|ドル円|為替|介入|外為/u', $joined)) {
        return [
            'code'  => 'fx',
            'lead'  => '外為宙域で発生した強い重力波が、輸出セクターの追い風と輸入コストの重圧を鋭く揺さぶっている。161円台後半の節目を巡る緊張感と次の水準を探る静かな熱気が漂っている。',
            'focus' => 'ドル円水準と通貨の攻防',
        ];
    }
    if (preg_match('/AI|半導体|NVIDIA|テック|ハイテク|データセンター/u', $joined)) {
        return [
            'code'  => 'tech',
            'lead'  => 'AIと半導体星系から放たれる莫大なエネルギーが、世界の資金潮流を揺さぶっている。成長期待と利益確定・過熱警戒が同じ宙域でせめぎ合っている。',
            'focus' => 'AI・半導体セクターの資金循環',
        ];
    }

    return [
        'code'  => 'general',
        'lead'  => '米金利高止まりと為替水準を睨みながら、次の材料に向けた資金の再配分が進んでいる。日米株式の調整と押し目買いの思惑が交錯し、航路の空気は張り詰めている。',
        'focus' => '日米株の調整と金利・為替の攻防',
    ];
}

function evaluateMarketMood(array $slots, array $newsList, string $dateKey): string {
    $score = 0.0;
    $weights = [
        'nk225' => 1.5,
        'topix' => 1.0,
        'dji'   => 1.5,
        'sp500' => 1.5,
        'ndx'   => 1.2,
        'btc'   => 0.8,
    ];

    foreach ($weights as $id => $w) {
        $pct = $slots[$id]['pct'] ?? null;
        if (is_numeric($pct)) {
            $score += ((float)$pct) * $w;
        }
    }

    if ($score >= 0.9) return 'good';
    if ($score <= -0.9) return 'bad';
    return 'neutral';
}

function buildEndRollEvents(array $eff, array $slots, array $newsList): array {
    $wd = $eff['wdNum'];
    $nk = $slots['nk225']['valText'];
    $topix = $slots['topix']['valText'];
    $dji = $slots['dji']['valText'];
    $sp500 = $slots['sp500']['valText'];
    $ndx = $slots['ndx']['valText'];
    $fx = $slots['usdjpy']['valText'];
    $us10y = $slots['us10y']['valText'];
    $wti = $slots['wti']['valText'];
    $gold = $slots['gold']['valText'];
    $btc = $slots['btc']['valText'];

    // 2026年12月16日（水）および各曜日向けの指標・イベント（終了済みの12月短観は除外）
    $weeklyCore = [
        3 => [
            '【日本指標】貿易統計・機械受注・国債入札スケジュール・日銀金融政策関連ヘッドライン',
            '【米国指標】米雇用統計（NFP・失業率）・米CPI/PCE・米住宅指標・週間石油在庫統計（EIA）',
            '【相場水準】日経平均 ' . $nk . ' / TOPIX ' . $topix . ' / S&P500 ' . $sp500 . ' / ナスダック ' . $ndx,
            '【為替・金利】ドル円 ' . $fx . ' / 米10年金利 ' . $us10y . ' / 日米金利差と当局発言',
            '【資源・暗号資産】金 ' . $gold . ' / 原油WTI ' . $wti . ' / ビットコイン ' . $btc,
            '【注目イベント】日銀金融政策決定会合・FOMC関連スケジュールと国内外の注目決算・需給動向',
        ],
    ];

    $defaultEvents = [
        '【日本指標】貿易統計・全国/東京CPI・景気動向指数・日銀金融政策関連スケジュール',
        '【米国指標】米雇用統計・米CPI/PCE・ISM景況指数・FOMC関連スケジュール',
        '【相場水準】日経平均 ' . $nk . ' / TOPIX ' . $topix . ' / NYダウ ' . $dji . ' / S&P500 ' . $sp500,
        '【為替・金利】ドル円 ' . $fx . ' / 米10年金利 ' . $us10y . ' / 為替水準と金利動向',
        '【資源・暗号資産】金 ' . $gold . ' / 原油WTI ' . $wti . ' / ビットコイン ' . $btc,
        '【注目イベント】中央銀行の金融政策スタンス・主要決算発表・地政学ヘッドライン',
    ];

    $events = $weeklyCore[$wd] ?? $defaultEvents;

    foreach ($newsList as $item) {
        $title = trim((string)($item['title'] ?? ''));
        if ($title !== '') {
            $events[] = '【注目ニュース】' . $title;
        }
    }

    $lines = [];
    foreach ($events as $idx => $item) {
        $num = str_pad((string)($idx + 1), 2, '0', STR_PAD_LEFT);
        $lines[] = "Events {$num} // {$item}";
    }
    return $lines;
}

function buildSfBriefingStory(array $eff, array $slots, array $newsList): string {
    $theme = detectMarketTheme($slots, $newsList, $eff['dateKey']);
    $mood  = evaluateMarketMood($slots, $newsList, $eff['dateKey']);
    $styleIdx = seededIndex('story-style-v13|' . $eff['dateKey'], 3);

    $nkVal    = $slots['nk225']['valText'];
    $topixVal = $slots['topix']['valText'];
    $djiVal   = $slots['dji']['valText'];
    $spVal    = $slots['sp500']['valText'];
    $ndxVal   = $slots['ndx']['valText'];
    $fxVal    = $slots['usdjpy']['valText'];
    $goldVal  = $slots['gold']['valText'];
    $wtiVal   = $slots['wti']['valText'];
    $us10yVal = $slots['us10y']['valText'];
    $btcVal   = $slots['btc']['valText'];

    $nkSentiment = "日経平均は{$nkVal}（TOPIX {$topixVal}）の圏内で上値の重さと押し目買いの思惑が交錯している。高値圏での利益確定売りやポジション調整の影がちらつく一方、下げ渋った局面では次の反発を狙う視線もくすぶり、東京市場の航路には緊張感が漂っている。";

    $usSentiment = "西の星系ニューヨークではNYダウが{$djiVal}、S&P500が{$spVal}、ナスダックが{$ndxVal}の水準で推移し、米10年金利（{$us10yVal}）の高止まりを睨みながらの神経戦が続いている。ハイテク・主力の値動きや金利水準を確かめる動きが優勢で、次の材料を待つ慎重な空気が広がっている。";

    $macroSentiment = "外為・コモディティ・デジタル資産の宙域にも、市場の深層心理がくっきりと映し出されている。ドル円は{$fxVal}付近で日米金利差と政策思惑を織り込み、金は{$goldVal}前後、原油は{$wtiVal}近辺、ビットコインは{$btcVal}付近でそれぞれの思惑を刻み続けている。";

    $n1 = $newsList[0]['title'] ?? '米金利高止まりと為替水準を巡る攻防が継続';
    $n2 = $newsList[1]['title'] ?? '日銀金融政策とFOMCの政策見通しを注視';
    $n3 = $newsList[2]['title'] ?? '主要セクターの利益確定と資金循環が進行';
    $n4 = $newsList[3]['title'] ?? '国内外の経済指標と要人発言に市場の視線が集中';

    $newsSection = "通信傍受ログが捉えた今日の主要シグナルは次の通りだ。\n\n"
                 . "第一のシグナルは「{$n1}」。\n\n"
                 . "第二のシグナルは「{$n2}」。\n\n"
                 . "第三のシグナルは「{$n3}」。\n\n"
                 . "第四のシグナルは「{$n4}」。";

    $act1List = [
        "遠い星域の観測船が、東京とニューヨークを結ぶ広大な金融航路の最新テレメトリを受信した。{$theme['lead']} 艦橋のメインスクリーンには「{$theme['focus']}」という重要タグが浮かび上がり、各機が次の進路を計っている。",
        "「第3警戒宙域、市場センサーに新たな波紋を検知。各機、スラスターの出力を整えて進路を確認せよ」。艦長の声がブリッジに響く。{$theme['lead']} いま市場参加者が最も注目しているのは、{$theme['focus']}だ。",
        "深宇宙中継局からの朝の観測ログが更新された。{$theme['lead']} {$theme['focus']}を軸に資金と感情の潮流が入れ替わりながら、新しい一日が始まろうとしている。",
    ];

    $act2 = "{$nkSentiment}\n\n{$usSentiment}\n\n{$macroSentiment}\n\n{$newsSection}";

    if ($mood === 'good') {
        $quoteLine = 'To infinity and beyond!';
    } elseif ($mood === 'bad') {
        $quoteLine = 'I have a bad feeling about this…';
    } else {
        $quoteLine = 'Wait and see.';
    }

    $endRollLines = buildEndRollEvents($eff, $slots, $newsList);
    $endRollBlock = "Economic Indicators & Events\n" . implode("\n\n", $endRollLines);

    return $act1List[$styleIdx]
         . "\n\n"
         . $act2
         . "\n\n"
         . $endRollBlock
         . "\n\n\n"
         . $quoteLine;
}

// メイン処理
$eff = getEffectiveJstInfo();
$forceRefresh = isset($_GET['refresh']) && $_GET['refresh'] === '1';

$cached = null;
if (is_file(CACHE_FILE)) {
    $rawCache = @file_get_contents(CACHE_FILE);
    if (is_string($rawCache)) {
        $decoded = json_decode($rawCache, true);
        if (is_array($decoded)) {
            $cached = $decoded;
        }
    }
}

if (!$forceRefresh && is_array($cached) && ($cached['dateKey'] ?? '') === $eff['dateKey'] && !empty($cached['story'])) {
    $cached['cacheHit'] = true;
    echo json_encode($cached, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$prevSlots = is_array($cached['slotsMap'] ?? null) ? $cached['slotsMap'] : null;

$marketResult = fetchMarketData($prevSlots);
$slotsMap     = $marketResult['slots'];
$newsList     = fetchEconomicNews($eff);
$storyText    = buildSfBriefingStory($eff, $slotsMap, $newsList);

$payload = [
    'ok'        => true,
    'cacheHit'  => false,
    'dateKey'   => $eff['dateKey'],
    'dotKey'    => $eff['dotKey'],
    'wdEn'      => $eff['wdEn'],
    'updatedAt' => $eff['updatedAt'],
    'liveCount' => $marketResult['liveCount'],
    'slotsMap'  => $slotsMap,
    'rows'      => array_values($slotsMap),
    'news'      => $newsList,
    'story'     => $storyText,
];

@file_put_contents(CACHE_FILE, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);

echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
