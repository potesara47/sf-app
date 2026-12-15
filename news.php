<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

date_default_timezone_set('Asia/Tokyo');

const CACHE_FILE = __DIR__ . '/market_cache_v5.json';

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
            'code'  => 'policy',
            'lead'  => '中央銀行の舵取りと金利の重力が、銀河全体の航路を大きく揺さぶり始めている。市場の視線は政策当局のわずかなニュアンスや債券市場の鼓動に吸い寄せられ、強気と警戒が紙一重で交錯している。',
            'focus' => '金融政策と金利水準の行方',
        ];
    }
    if (preg_match('/円安|円高|ドル円|為替|介入|外為/u', $joined)) {
        return [
            'code'  => 'fx',
            'lead'  => '外為宙域で発生した強い重力波が、輸出セクターの追い風と輸入コストの重圧を鋭く揺さぶっている。ディーラーや投資家の間には、節目を巡る緊張感と次の水準を探る静かな熱気が漂っている。',
            'focus' => '為替レートの水準と通貨の攻防',
        ];
    }
    if (preg_match('/AI|半導体|NVIDIA|テック|ハイテク|データセンター/u', $joined)) {
        return [
            'code'  => 'tech',
            'lead'  => 'AIと半導体星系から放たれる莫大なエネルギーが、世界の資金潮流を一気に引き寄せている。成長期待に沸く高揚感と、過熱やバリュエーションを気にする冷静な視線が同じ宙域でせめぎ合っている。',
            'focus' => 'AIインフラと半導体セクターの熱量',
        ];
    }
    if (preg_match('/原油|資源|OPEC|中東|エネルギー|金価格|ゴールド/u', $joined)) {
        return [
            'code'  => 'commodity',
            'lead'  => '資源ベルトと安全資産の宙域で警戒シグナルが明滅し、市場のムードには防御と攻めの両面が入り混じっている。インフレ再燃への懸念と有事・ヘッジ需要が交差するなか、参加者は慎重に足元を確かめている。',
            'focus' => '原油と金をはじめとする資源価格の変動',
        ];
    }

    $nkPct = $slots['nk225']['pct'] ?? 0.0;
    if (is_numeric($nkPct) && abs((float)$nkPct) >= 1.2) {
        return [
            'code'  => 'volatility',
            'lead'  => '東京とニューヨークを結ぶ主要航路で大きな推進力と揺り戻しが交錯し、計器が大きく振れている。値動きの荒さに胸が高鳴る声がある一方、急変動についていけるか試されるヒリヒリとした空気が広がっている。',
            'focus' => '主要指数のボラティリティ拡大と資金選別',
        ];
    }

    return [
        'code'  => 'general',
        'lead'  => '静かな宇宙空間の奥底で、次の大きなトレンドに向けた資金の地殻変動が着実に進行している。派手な乱高下はなくとも、市場の底流には次の一手を測る独特の静けさと探り合いが満ちている。',
        'focus' => '日米株式の底堅さと次なる材料待ちの攻防',
    ];
}

function evaluateMarketMood(array $slots, array $newsList): string {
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

    $joined = implode(' ', array_column($newsList, 'title'));
    if (preg_match('/急落|暴落|下落|悪化|警戒|懸念|赤字|減速|後退|ショック|混乱/u', $joined)) {
        $score -= 1.2;
    }
    if (preg_match('/上昇|高値|回復|好調|増加|拡大|支援|最高|突破|買い/u', $joined)) {
        $score += 1.0;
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

    $weeklyCore = [
        0 => [
            '週明けアジア市場の寄り付き気配・日経平均先物動向',
            '週末に報じられた海外ニュース・地政学ヘッドラインの消化',
            'ドル円（' . $fx . '）の週初オープン水準と実需フロー',
            '米10年金利（' . $us10y . '）と日米金利差のスタートライン',
            '原油（' . $wti . '）・金（' . $gold . '）の週明けレンジ形成',
            'ビットコイン（' . $btc . '）の週末値動きとリスク選好度',
            '今週控える日米主要経済指標・中央銀行イベントの全体像',
        ],
        1 => [
            '日経平均（' . $nk . '）・TOPIX（' . $topix . '）前場・後場の需給と先物主導の値動き',
            'NYダウ（' . $dji . '）・S&P500（' . $sp500 . '）・ナスダック（' . $ndx . '）の米国市場動向',
            '米小売売上高・鉱工業生産・NY連銀製造業景況指数など経済指標',
            '日銀・政府要人発言と国内債券・国債入札への市場反応',
            'ドル円（' . $fx . '）と米10年金利（' . $us10y . '）の連動性・節目攻防',
            '半導体・AI関連セクターの資金循環と出来高動向',
            '原油（' . $wti . '）・金（' . $gold . '）の需給バランスとインフレ警戒',
        ],
        2 => [
            '国内企業決算・業績修正と業種間ローテーション',
            '米住宅着工件数・建設支出・経済指標とFRB高官発言',
            '日経平均（' . $nk . '）とTOPIX（' . $topix . '）の主力大型株の動向',
            'NYダウ（' . $dji . '）・ナスダック（' . $ndx . '）のテック・景気敏感株のバランス',
            '米10年金利（' . $us10y . '）の推移と株式バリュエーションへの影響',
            'ドル円（' . $fx . '）の為替水準と輸出入企業への思惑',
            '金（' . $gold . '）・原油（' . $wti . '）・ビットコイン（' . $btc . '）の連動性',
        ],
        3 => [
            '日銀金融政策・国債買い入れオペや政策思惑を巡る観測',
            '週央の米国経済指標・週間石油在庫統計（EIA）の発表',
            '日経平均（' . $nk . '）・S&P500（' . $sp500 . '）のトレンド継続性と押し目買い意欲',
            'FRB当局者の発言とFOMC・金利先物市場の織り込み変化',
            'ドル円（' . $fx . '）のレンジ突破または押し戻しの攻防',
            '米10年金利（' . $us10y . '）とイールドカーブの形状変化',
            '原油（' . $wti . '）・金（' . $gold . '）・ビットコイン（' . $btc . '）のボラティリティ',
        ],
        4 => [
            '米新規失業保険申請件数・フィラデルフィア連銀景況指数など労働・景気指標',
            '日米の経済指標と金利差を背景としたドル円（' . $fx . '）の方向感',
            '日経平均（' . $nk . '）・TOPIX（' . $topix . '）の信用需給・海外投資家フロー',
            'NYダウ（' . $dji . '）・S&P500（' . $sp500 . '）・ナスダック（' . $ndx . '）の指数寄与度',
            '米10年金利（' . $us10y . '）の変動と金融・グロース株への波及',
            '原油（' . $wti . '）・金（' . $gold . '）の資源価格トレンド',
            '週末を前にしたポジション調整とリスク管理の動き',
        ],
        5 => [
            '米雇用統計・PCEデフレータ・ミシガン大消費者信頼感指数など重要指標',
            '週末を控えた国内外の利益確定・持ち高調整フロー',
            'NYダウ（' . $dji . '）・ナスダック（' . $ndx . '）の週間騰落と引け味',
            '日経平均（' . $nk . '）・TOPIX（' . $topix . '）の週間パフォーマンスと来週への布石',
            'ドル円（' . $fx . '）と米10年金利（' . $us10y . '）の週末クローズ水準',
            '金（' . $gold . '）・原油（' . $wti . '）の週末リスクヘッジ需要',
            'ビットコイン（' . $btc . '）の週末流動性とセンチメント',
        ],
        6 => [
            '週末のグローバル株式・債券・為替・商品市場の総括',
            '来週の主要経済指標カレンダー・中央銀行イベントの事前確認',
            '地政学リスク・通商政策・規制動向に関する最新報道チェック',
            '日経平均（' . $nk . '）・NYダウ（' . $dji . '）の週足チャートと節目確認',
            'ドル円（' . $fx . '）・米10年金利（' . $us10y . '）の週次トレンド振り返り',
            '金（' . $gold . '）・原油（' . $wti . '）・ビットコイン（' . $btc . '）の週次動向',
            '週明けマーケットオープンに向けた情報整理と待機',
        ],
    ];

    $events = $weeklyCore[$wd] ?? $weeklyCore[2];

    foreach ($newsList as $item) {
        $title = trim((string)($item['title'] ?? ''));
        if ($title !== '') {
            $events[] = '注目ヘッドライン // ' . $title;
        }
    }

    $lines = [];
    foreach ($events as $idx => $item) {
        $num = str_pad((string)($idx + 1), 2, '0', STR_PAD_LEFT);
        $lines[] = "EVENT {$num} // {$item}";
    }
    return $lines;
}

function buildSfBriefingStory(array $eff, array $slots, array $newsList): string {
    $theme = detectMarketTheme($slots, $newsList);
    $mood  = evaluateMarketMood($slots, $newsList);
    $styleIdx = seededIndex('story-style-v4|' . $eff['dateKey'], 3);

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

    $nkDir  = $slots['nk225']['dir'] ?? 'flat';
    $djiDir = $slots['dji']['dir'] ?? 'flat';

    $nkSentiment = $nkDir === 'up'
        ? "日経平均は{$nkVal}（TOPIX {$topixVal}）の圏内で買い意欲がじわりと滲み、押し目ではすかさず拾う動きが見られる。もっとも、高値圏では利食いを急ぐ声もくすぶり、歓喜と警戒が同じデッキで交差する熱気を帯びている。"
        : ($nkDir === 'down'
            ? "日経平均は{$nkVal}（TOPIX {$topixVal}）の領域で重たい空気に包まれ、戻り売りやポジション整理の影がちらついている。パニックとまでは言えずとも、もう一段の冷え込みを恐れる慎重な視線が戦場を覆っている。"
            : "日経平均は{$nkVal}（TOPIX {$topixVal}）付近で大きく傾ききらず、強気派と慎重派が互いの出方をうかがう膠着の空気が漂っている。大きく踏み込みたい衝動と、様子を見たい本能が静かに綱引きを続けている。");

    $usSentiment = $djiDir === 'up'
        ? "西の星系ニューヨークではNYダウが{$djiVal}、S&P500が{$spVal}、ナスダックが{$ndxVal}と底堅さを保ち、リスクオンの灯火がまだ消えていないことを示している。金利（{$us10yVal}）を気にしながらも、好材料には素直に反応しようとする前向きなムードが息づいている。"
        : ($djiDir === 'down'
            ? "西の星系ニューヨークではNYダウが{$djiVal}、S&P500が{$spVal}、ナスダックが{$ndxVal}と逆風に晒され、高値警戒や金利（{$us10yVal}）の重さが投資家の背中を冷やしている。強気だったはずの空気にも迷いが生じ、防衛ラインを意識する声が増えている。"
            : "西の星系ニューヨークではNYダウが{$djiVal}、S&P500が{$spVal}、ナスダックが{$ndxVal}のレンジで踏みとどまり、米10年金利（{$us10yVal}）を睨みながらの神経戦が続いている。明確なトレンドが出るまでは無理をしない、という静かな緊張感が漂う。");

    $macroSentiment = "外為・コモディティ・デジタル資産の宙域にも、市場の深層心理がくっきりと映し出されている。ドル円は{$fxVal}付近で日米金利差と政策思惑を織り込み、通貨の行方を追うトレーダーたちの視線は一瞬たりとも緩まない。安全資産の金は{$goldVal}前後で不確実性への備えを映し、原油は{$wtiVal}近辺で景気と供給の綱引きを物語る。さらにビットコインは{$btcVal}付近で、リスクを取るか引くかという市場の体温をむき出しのまま刻んでいる。";

    $n1 = $newsList[0]['title'] ?? '主要市場の動向に注目が集まる';
    $n2 = $newsList[1]['title'] ?? '為替と金利のバランスを巡る議論が継続';
    $n3 = $newsList[2]['title'] ?? '企業業績と成長分野への選別投資が進行';

    $newsSection = "通信傍受ログが捉えた今日の主要シグナルは、市場の感情を揺さぶる生々しい断片ばかりだ。\n\n"
                 . "第一のシグナルは「{$n1}」。この報せが流れた瞬間、観測スクリーンの向こう側では期待のざわめきと疑念の視線が交差し、参加者の思惑が複雑に絡み合った。\n\n"
                 . "第二のシグナルは「{$n2}」。単なる数字の背景にある思惑や次の展開を読む力が問われ、短期筋の素早い反応と中長期勢の冷静な観察がぶつかり合っている。\n\n"
                 . "第三のシグナルは「{$n3}」。ニュースの行間に潜む温度変化をどう受け止めるかによって、同じ航路を見ていてもまったく違う景色が広がっている。";

    $act1List = [
        "遠い星域の観測船が、東京とニューヨークを結ぶ広大な金融航路の最新テレメトリを受信した。{$theme['lead']} 艦橋のメインスクリーンには「{$theme['focus']}」という重要タグが浮かび上がり、無数の艦影が次の進路を計りながら静まり返っている。",
        "「第3警戒宙域、市場センサーに新たな波紋を検知。各機、スラスターの出力を整えて進路を確認せよ」。艦長の声がブリッジに響く。{$theme['lead']} いま銀河の市場参加者が最も神経を尖らせているのは、{$theme['focus']}だ。",
        "深宇宙中継局からの朝の観測ログが更新された。{$theme['lead']} 表面上は静かに見える航路の下でも、{$theme['focus']}を軸に巨大な資金と感情の潮流が絶えず入れ替わっている。",
    ];

    $act2 = "{$nkSentiment}\n\n{$usSentiment}\n\n{$macroSentiment}\n\n{$newsSection}";

    if ($mood === 'good') {
        $quoteLine = "\"To infinity and beyond!\"";
    } elseif ($mood === 'bad') {
        $quoteLine = "\"I have a bad feeling about this…\"";
    } else {
        $neutralQuotes = [
            "\"Stay on target.\"",
            "\"Watch the sensors closely.\"",
            "\"Hold steady on this course.\"",
        ];
        $quoteLine = $neutralQuotes[$styleIdx % count($neutralQuotes)];
    }

    $endRollLines = buildEndRollEvents($eff, $slots, $newsList);
    $endRollBlock = "========================================\n"
                  . "MARKET END ROLL\n"
                  . "ECONOMIC INDICATORS & WATCH EVENTS\n"
                  . "========================================\n"
                  . implode("\n\n", $endRollLines)
                  . "\n\n========================================\n"
                  . "END OF TRANSMISSION\n"
                  . "========================================";

    return $act1List[$styleIdx] . "\n\n" . $act2 . "\n\n" . $quoteLine . "\n\n" . $endRollBlock;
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
