<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

date_default_timezone_set('Asia/Tokyo');

const CACHE_FILE = __DIR__ . '/market_cache.json';

function getEffectiveJstInfo(): array {
    // 朝7:30を日付の切り替わり基準にする
    $shifted = time() - (7 * 3600 + 30 * 60);
    $wdList = ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'];
    return [
        'dateKey' => date('Y-m-d', $shifted),
        'dotKey'  => date('Y.m.d', $shifted),
        'wdEn'    => $wdList[(int)date('w', $shifted)],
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
        'nk225'  => ['id' => 'nk225',  'label' => '日経平均',     'price' => 57565.0,   'pct' => null, 'fmt' => 'jpNum',   'valText' => '57,565円',   'chgText' => '基準値', 'dir' => 'flat', 'source' => 'REF'],
        'topix'  => ['id' => 'topix',  'label' => 'TOPIX',        'price' => 3890.40,   'pct' => null, 'fmt' => 'dec2',    'valText' => '3,890.40',   'chgText' => '基準値', 'dir' => 'flat', 'source' => 'REF'],
        'dji'    => ['id' => 'dji',    'label' => 'NYダウ',       'price' => 48994.0,   'pct' => null, 'fmt' => 'usdNum',  'valText' => '$48,994',    'chgText' => '基準値', 'dir' => 'flat', 'source' => 'REF'],
        'sp500'  => ['id' => 'sp500',  'label' => 'S&P500',       'price' => 6827.41,   'pct' => null, 'fmt' => 'dec2',    'valText' => '6,827.41',   'chgText' => '基準値', 'dir' => 'flat', 'source' => 'REF'],
        'ndx'    => ['id' => 'ndx',    'label' => 'ナスダック',   'price' => 23149.85,  'pct' => null, 'fmt' => 'dec2',    'valText' => '23,149.85',  'chgText' => '基準値', 'dir' => 'flat', 'source' => 'REF'],
        'usdjpy' => ['id' => 'usdjpy', 'label' => 'ドル/円',      'price' => 161.21,    'pct' => null, 'fmt' => 'jpyFx',   'valText' => '161.21円',   'chgText' => '基準値', 'dir' => 'flat', 'source' => 'REF'],
        'gold'   => ['id' => 'gold',   'label' => '金(GOLD)',     'price' => 2718.5,    'pct' => null, 'fmt' => 'usdDec1', 'valText' => '$2,718.5',   'chgText' => '基準値', 'dir' => 'flat', 'source' => 'REF'],
        'wti'    => ['id' => 'wti',    'label' => '原油(WTI)',    'price' => 78.40,     'pct' => null, 'fmt' => 'usdDec2', 'valText' => '$78.40',     'chgText' => '基準値', 'dir' => 'flat', 'source' => 'REF'],
        'us10y'  => ['id' => 'us10y',  'label' => '米10年金利',   'price' => 4.85,      'pct' => null, 'fmt' => 'pct',     'valText' => '4.85%',      'chgText' => '基準値', 'dir' => 'flat', 'source' => 'REF'],
        'btc'    => ['id' => 'btc',    'label' => 'ビットコイン', 'price' => 7774000.0, 'pct' => null, 'fmt' => 'jpyNum',  'valText' => '¥7,774,000', 'chgText' => '基準値', 'dir' => 'flat', 'source' => 'REF'],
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
    // 前回キャッシュがあればベースに引き継ぐ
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

    // ドル円のバックアップ（open.er-api.com）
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

    // ビットコインのバックアップ（CoinGecko）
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
    // 媒体名サフィックスを除去
    $t = preg_replace('/\s*[-｜|]\s*(NHKニュース|Yahoo!ニュース|ロイター|ブルームバーグ|日本経済新聞|時事通信|共同通信).*$/u', '', $t) ?? $t;
    $t = preg_replace('/\s+/u', ' ', trim($t)) ?? trim($t);
    return $t;
}

function fetchEconomicNews(?array $prevNews): array {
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

    if (is_array($prevNews) && count($prevNews) > 0) {
        return $prevNews;
    }

    return [
        ['title' => '日米の金融政策と長期金利の動向に市場の視線が集中', 'source' => '観測ログ'],
        ['title' => '半導体やAI関連銘柄の資金循環と為替水準を巡る攻防が継続', 'source' => '観測ログ'],
        ['title' => '原油と金相場の変動を受け、国内外の投資家心理は慎重姿勢を維持', 'source' => '観測ログ'],
    ];
}

function detectMarketTheme(array $slots, array $newsList): array {
    $joined = implode(' ', array_column($newsList, 'title'));

    if (preg_match('/日銀|利上げ|利下げ|FRB|FOMC|金利|国債|金融政策|インフレ|物価/u', $joined)) {
        return [
            'code' => 'policy',
            'lead' => '中央銀行の舵取りと金利の重力が、銀河全体の航路を大きく揺さぶり始めている。',
            'focus' => '金融政策と金利水準の行方',
        ];
    }
    if (preg_match('/円安|円高|ドル円|為替|介入|外為/u', $joined)) {
        return [
            'code' => 'fx',
            'lead' => '外為宙域で発生した強い重力波が、輸出と内需のバランスに鋭い波紋を広げている。',
            'focus' => '為替レートの水準と通貨の攻防',
        ];
    }
    if (preg_match('/AI|半導体|NVIDIA|テック|ハイテク|データセンター/u', $joined)) {
        return [
            'code' => 'tech',
            'lead' => 'AIと半導体星系から放たれる莫大なエネルギーが、世界の資金潮流を一気に引き寄せている。',
            'focus' => 'AIインフラと半導体セクターの熱量',
        ];
    }
    if (preg_match('/原油|資源|OPEC|中東|エネルギー|金価格|ゴールド/u', $joined)) {
        return [
            'code' => 'commodity',
            'lead' => '資源ベルトと安全資産の宙域で警戒信号が点滅し、艦隊の燃料コストと防衛ラインが試されている。',
            'focus' => '原油と金をはじめとする資源価格の変動',
        ];
    }

    $nkPct = $slots['nk225']['pct'] ?? 0.0;
    if (is_numeric($nkPct) && abs((float)$nkPct) >= 1.2) {
        return [
            'code' => 'volatility',
            'lead' => '東京とニューヨークを結ぶ主要航路で大きな推進力と揺り戻しが交錯し、計器が大きく振れている。',
            'focus' => '主要指数のボラティリティ拡大と資金選別',
        ];
    }

    return [
        'code' => 'general',
        'lead' => '静かな宇宙空間の奥底で、次の大きなトレンドに向けた資金の地殻変動が着実に進行している。',
        'focus' => '日米株式の底堅さと次なる材料待ちの攻防',
    ];
}

function describeMove(array $slot, string $upWord, string $downWord, string $flatWord): string {
    $dir = $slot['dir'] ?? 'flat';
    if ($dir === 'up') return $upWord;
    if ($dir === 'down') return $downWord;
    return $flatWord;
}

function buildSfBriefingStory(array $eff, array $slots, array $newsList): string {
    $theme = detectMarketTheme($slots, $newsList);
    $styleIdx = seededIndex('story-style|' . $eff['dateKey'], 4);

    $nkVal  = $slots['nk225']['valText'];
    $djiVal = $slots['dji']['valText'];
    $fxVal  = $slots['usdjpy']['valText'];
    $btcVal = $slots['btc']['valText'];
    $goldVal = $slots['gold']['valText'];

    $nkTone = describeMove(
        $slots['nk225'],
        '買いの推進力を得て上値を試す展開となり',
        '利益確定と警戒の重力に押されながら下値を探る展開となり',
        '方向感を見極めながら足場を固める展開となり'
    );
    $djiTone = describeMove(
        $slots['dji'],
        '底堅い資金流入に支えられて高度を維持している。',
        '金利やバリュエーションへの警戒感から上値の重い航行を強いられている。',
        '次の経済指標を前に静かな神経戦を続けている。'
    );

    $n1 = $newsList[0]['title'] ?? '主要市場の動向に注目が集まる';
    $n2 = $newsList[1]['title'] ?? '為替と金利のバランスを巡る議論が継続';
    $n3 = $newsList[2]['title'] ?? '企業業績と成長分野への選別投資が進行';

    // 第1幕：導入（観測ログ・テーマ提示）
    $act1List = [
        "遠い星域の観測船が、東京とニューヨークを結ぶ広大な金融航路の最新テレメトリを受信した。{$theme['lead']} 艦橋のメインスクリーンには「{$theme['focus']}」という重要タグが浮かび上がり、各セクターの艦隊が次の針路を慎重に測っている。",
        "「第3警戒宙域、市場センサーに新たな波紋を検知。各機、スラスターの出力を整えて進路を確認せよ」。艦長の声がブリッジに響く。{$theme['lead']} いま銀河の投資家たちが最も神経を尖らせているのは、{$theme['focus']}だ。",
        "深宇宙中継局からの朝の観測ログが更新された。{$theme['lead']} 表面上は静かに見える航路の下でも、{$theme['focus']}を軸に巨大な資金の潮流が絶えず入れ替わっている。",
        "「艦長、通信回線に最新の相場データが入電しました！」。モニターに映し出された市場の脈拍は、期待と警戒が同居する独特のリズムを刻んでいる。{$theme['lead']} 本日の焦点は{$theme['focus']}に集まっている。",
    ];

    // 第2幕：相場戦況＋最新ニュース3本
    $act2 = "東京戦線では、日経平均が{$nkVal}付近で{$nkTone} 投資家の視線は個別企業の収益力と外部環境の変化へと注がれている。一方、西の星系ニューヨークではNYダウが{$djiVal}近辺で推移し、{$djiTone}\n\n"
          . "外為と資源の宙域でも緊張は解けていない。ドル円は{$fxVal}圏内で日米の金利差と政策思惑を映し出し、安全資産の金は{$goldVal}前後、さらにデジタル資産のビットコインは{$btcVal}付近でリスク選好と警戒の狭間を往来している。\n\n"
          . "通信傍受ログには、今日の空気を象徴する3つのシグナルが記録されている。第一に「{$n1}」、第二に「{$n2}」、そして第三に「{$n3}」という動きだ。これらの材料が複雑に絡み合い、短期の思惑と中長期の視点を交錯させている。";

    // 第3幕：結び（名セリフ調・冷静な指針）
    $act3List = [
        "光速の突進で一気に飛び込むよりも、いまは艦橋の計器と自らの余力を確かめる時だ。銀河の航路はいつでもノイズと希望を同時に運んでくる。焦らず、慌てず、自分のバイオリズムと冷静な視点を整えながら、次の跳躍に向けて静かに舵を握ろう。",
        "「見せてもらおうか、今日の相場の実力とやらを」——そう呟きたくなるような緊張感のなかでも、無茶な突撃はエネルギーを浪費するだけだ。戦況を見極め、余力を残したまま冷静に次の一手を選ぼう。",
        "「まだ慌てるような時間じゃない」。焦ってブースターを吹かしても、視界が狭まるだけだ。情報に振り回されず、今日の自分のコンディションとデータを確認したうえで、落ち着いた航路を定めよう。",
        "宇宙のどこにいても、焦りは航路を狂わせる。深呼吸してフォースを整え、目先のノイズに心を奪われず、自分のペースで一歩ずつ前へ進もう。",
    ];

    return $act1List[$styleIdx] . "\n\n" . $act2 . "\n\n" . $act3List[$styleIdx];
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

// 当日（JST 07:30基準）の有効キャッシュがあれば即返す
if (!$forceRefresh && is_array($cached) && ($cached['dateKey'] ?? '') === $eff['dateKey'] && !empty($cached['story'])) {
    $cached['cacheHit'] = true;
    echo json_encode($cached, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$prevSlots = is_array($cached['slotsMap'] ?? null) ? $cached['slotsMap'] : null;
$prevNews  = is_array($cached['news'] ?? null) ? $cached['news'] : null;

$marketResult = fetchMarketData($prevSlots);
$slotsMap     = $marketResult['slots'];
$newsList     = fetchEconomicNews($prevNews);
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
②
