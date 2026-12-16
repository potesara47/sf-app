<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

date_default_timezone_set('Asia/Tokyo');

const CACHE_FILE = __DIR__ . '/market_cache_v12.json';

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

    // フィード取得失敗時も日付ごとのローテーションで日替わりになるようにする
    $pool = [
        ['title' => '日米の金融政策と長期金利の動向に市場の視線が集中', 'source' => '観測ログ'],
        ['title' => '半導体やAI関連銘柄の資金循環と為替水準を巡る攻防が継続', 'source' => '観測ログ'],
        ['title' => '原油と金相場の変動を受け、国内外の投資家心理は慎重姿勢を維持', 'source' => '観測ログ'],
        ['title' => '主要企業の業績見通しと海外投資家の需給バランスを点検', 'source' => '観測ログ'],
        ['title' => 'ドル円相場と日米金利差の行方を巡り外為市場の緊張感が持続', 'source' => '観測ログ'],
        ['title' => '米国景気指標と中央銀行要人の発言を前に様子見ムードも交錯', 'source' => '観測ログ'],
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

    $generalLeads = [
        '静かな宇宙空間の奥底で、次の大きなトレンドに向けた資金の地殻変動が着実に進行している。派手な乱高下はなくとも、市場の底流には次の一手を測る独特の静けさと探り合いが満ちている。',
        '観測スクリーンの前では、目先の値動きに一喜一憂する声と、次なる材料を待つ静かな視線が交差している。星間航路の空気は張り詰め、わずかなシグナルにも敏感な反応が走っている。',
        '銀河の金融航路では、これまでの流れを引き継ぎながらも次の方向性を探る動きが続いている。攻める機体と守りを固める機体がそれぞれの軌道を描きながら、新たな局面をうかがっている。',
    ];

    return [
        'code'  => 'general',
        'lead'  => $generalLeads[seededIndex('theme-general|' . $dateKey, count($generalLeads))],
        'focus' => '日米株式の底堅さと次なる材料待ちの攻防',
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

    $joined = implode(' ', array_column($newsList, 'title'));
    if (preg_match('/急落|暴落|下落|悪化|警戒|懸念|赤字|減速|後退|ショック|混乱/u', $joined)) {
        $score -= 1.2;
    }
    if (preg_match('/上昇|高値|回復|好調|増加|拡大|支援|最高|突破|買い/u', $joined)) {
        $score += 1.0;
    }

    if ($score >= 0.9) return 'good';
    if ($score <= -0.9) return 'bad';

    $cycle = ['neutral', 'good', 'neutral', 'bad'];
    return $cycle[seededIndex('mood-cycle|' . $dateKey, count($cycle))];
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
            '【日本指標】日銀金融政策決定会合・国債入札スケジュール・景気動向指数',
            '【米国指標】FOMC議事要旨・米雇用統計（NFP・失業率）・米CPI/PCE',
            '【相場水準】日経平均 ' . $nk . ' / TOPIX ' . $topix . ' / NYダウ ' . $dji . ' / S&P500 ' . $sp500,
            '【為替・金利】ドル円 ' . $fx . ' / 米10年金利 ' . $us10y . ' / 日米金利差',
            '【資源・暗号資産】原油WTI ' . $wti . ' / 金 ' . $gold . ' / ビットコイン ' . $btc,
            '【注目イベント】週明けアジア・欧州・米国市場オープンと地政学・通商ヘッドライン',
            '【注目イベント】今週の主要決算発表と中央銀行総裁・FRB要人発言',
        ],
        1 => [
            '【日本指標】日銀金融政策・国債買い入れ・全国CPI・機械受注・貿易統計',
            '【米国指標】米小売売上高・鉱工業生産・NY連銀製造業景況指数・JOLTS求人',
            '【相場水準】日経平均 ' . $nk . ' / TOPIX ' . $topix . ' / ナスダック ' . $ndx,
            '【為替・金利】ドル円 ' . $fx . ' / 米10年金利 ' . $us10y . ' / 財務省・日銀要人発言',
            '【資源・暗号資産】原油WTI ' . $wti . ' / 金 ' . $gold . ' / ビットコイン ' . $btc,
            '【注目イベント】国内主力株の決算・業績修正と海外投資家需給動向',
            '【注目イベント】米国債入札結果とハイテク・半導体セクターの資金流入',
        ],
        2 => [
            '【日本指標】日銀政策動向・企業物価指数・景気ウォッチャー調査・工作機械受注',
            '【米国指標】米住宅着工件数・建設支出・耐久財受注・FOMC/FRB高官講演',
            '【相場水準】日経平均 ' . $nk . ' / TOPIX ' . $topix . ' / NYダウ ' . $dji . ' / S&P500 ' . $sp500,
            '【為替・金利】ドル円 ' . $fx . ' / 米10年金利 ' . $us10y . ' / 為替介入警戒ライン',
            '【資源・暗号資産】金 ' . $gold . ' / 原油WTI ' . $wti . ' / ビットコイン ' . $btc,
            '【注目イベント】週央の国内企業決算・セクターローテーションと出来高推移',
            '【注目イベント】米金利変動を受けたグロース株・金融株の反応',
        ],
        3 => [
            '【日本指標】日銀金融政策・日銀短観・実質賃金・家計調査・対外対内証券売買契約',
            '【米国指標】米GDP・ISM製造業/非製造業景況指数・週間石油在庫統計（EIA）',
            '【相場水準】日経平均 ' . $nk . ' / S&P500 ' . $sp500 . ' / ナスダック ' . $ndx,
            '【為替・金利】ドル円 ' . $fx . ' / 米10年金利 ' . $us10y . ' / イールドカーブ動向',
            '【資源・暗号資産】原油WTI ' . $wti . ' / 金 ' . $gold . ' / ビットコイン ' . $btc,
            '【注目イベント】中央銀行の金融政策スタンスと政策金利織り込みの変化',
            '【注目イベント】資源価格・エネルギー需給とグローバルリスクセンチメント',
        ],
        4 => [
            '【米国指標】米新規失業保険申請件数・フィラデルフィア連銀景況指数・中古住宅販売',
            '【日本指標】日銀金融政策関連・東京CPI・鉱工業生産・有効求人倍率',
            '【相場水準】日経平均 ' . $nk . ' / TOPIX ' . $topix . ' / NYダウ ' . $dji,
            '【為替・金利】ドル円 ' . $fx . ' / 米10年金利 ' . $us10y . ' / 日米金利差・実需フロー',
            '【資源・暗号資産】原油WTI ' . $wti . ' / 金 ' . $gold . ' / ビットコイン ' . $btc,
            '【注目イベント】米労働市場データとFRB高官発言による金利・為替の揺れ',
            '【注目イベント】週末を控えたポジション調整と主要指数の節目攻防',
        ],
        5 => [
            '【米国指標】米雇用統計（非農業部門雇用者数・失業率）・米CPI・PCEデフレータ・ミシガン大指数',
            '【日本指標】日銀会合・景気動向・家計支出・国際収支',
            '【相場水準】NYダウ ' . $dji . ' / S&P500 ' . $sp500 . ' / ナスダック ' . $ndx,
            '【相場水準】日経平均 ' . $nk . ' / TOPIX ' . $topix . ' / ドル円 ' . $fx,
            '【金利・資源・暗号資産】米10年金利 ' . $us10y . ' / 金 ' . $gold . ' / 原油WTI ' . $wti . ' / BTC ' . $btc,
            '【注目イベント】週末クローズに向けた利益確定・持ち高整理とボラティリティ',
            '【注目イベント】来週の主要経済指標・中央銀行イベントへの備え',
        ],
        6 => [
            '【週間総括】日米株式（日経 ' . $nk . ' / NYダウ ' . $dji . ' / S&P500 ' . $sp500 . '）の週次動向',
            '【為替・金利総括】ドル円 ' . $fx . ' と米10年金利 ' . $us10y . ' の週間レンジ・節目確認',
            '【資源・暗号資産総括】金 ' . $gold . ' / 原油WTI ' . $wti . ' / ビットコイン ' . $btc . ' の週次推移',
            '【来週の重要指標】FOMC・日銀会合・雇用統計・CPI・PCE・ISMのスケジュール確認',
            '【注目イベント】週末の地政学情勢・通商政策・金融当局ヘッドラインの点検',
            '【注目イベント】来週の決算発表・セクター動向に向けた情報整理',
        ],
    ];

    $events = $weeklyCore[$wd] ?? $weeklyCore[3];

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
    $styleIdx = seededIndex('story-style-v12|' . $eff['dateKey'], 3);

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
        ? "日経平均は{$nkVal}（TOPIX {$topixVal}）の圏内で買い意欲がじわりと滲み、押し目ではすかさず拾う動きが見られる。高値圏では利食いを急ぐ声もくすぶり、歓喜と警戒が同じデッキで交差する熱気を帯びている。東京市場のフロアには「乗り遅れたくない」という焦燥と、「ここで飛びついていいのか」という慎重論が渦巻き、強気派の足取りにもどこか確かめるような呼吸が混じる。"
        : ($nkDir === 'down'
            ? "日経平均は{$nkVal}（TOPIX {$topixVal}）の領域で重たい空気に包まれ、戻り売りやポジション整理の影がちらついている。パニックとまでは言えずとも、もう一段の冷え込みを恐れる慎重な視線が戦場を覆っている。売りが売りを呼ぶ気配に身構える声がある一方、下げ渋った瞬間の反発を狙う逆張り勢の視線も鋭く、重苦しさと緊張感が張り詰めている。"
            : "日経平均は{$nkVal}（TOPIX {$topixVal}）付近で大きく傾ききらず、強気派と慎重派が互いの出方をうかがう膠着の空気が漂っている。大きく踏み込みたい衝動と、様子を見たい本能が静かに綱引きを続けている。材料待ちの静けさの裏側では、いつ均衡が破れても動けるようにと誰もが指先を計器に添えている。");

    $usSentiment = $djiDir === 'up'
        ? "西の星系ニューヨークではNYダウが{$djiVal}、S&P500が{$spVal}、ナスダックが{$ndxVal}と底堅さを保ち、リスクオンの灯火がまだ消えていないことを示している。金利（{$us10yVal}）を気にしながらも、好材料には素直に反応しようとする前向きなムードが息づいている。ただし相場全体が浮かれきっているわけではなく、上値を追う熱狂のすぐ隣に「次の指標で空気が変わるかもしれない」という冷静な警戒心が同居している。"
        : ($djiDir === 'down'
            ? "西の星系ニューヨークではNYダウが{$djiVal}、S&P500が{$spVal}、ナスダックが{$ndxVal}と逆風に晒され、高値警戒や金利（{$us10yVal}）の重さが投資家の背中を冷やしている。強気だったはずの空気にも迷いが生じ、防衛ラインを意識する声が増えている。下げ幅が広がるたびに胃が締め付けられるような重さが漂い、強気の信念が試される局面が続いている。"
            : "西の星系ニューヨークではNYダウが{$djiVal}、S&P500が{$spVal}、ナスダックが{$ndxVal}のレンジで踏みとどまり、米10年金利（{$us10yVal}）を睨みながらの神経戦が続いている。明確なトレンドが出るまでは無理をしない、という静かな緊張感が漂う。強気も弱気も決定打を欠き、次の経済指標や要人発言のひとことで空気を一変させかねない張り詰めた静寂が広がっている。");

    $macroSentiment = "外為・コモディティ・デジタル資産の宙域にも、市場の深層心理がくっきりと映し出されている。ドル円は{$fxVal}付近で日米金利差と政策思惑を織り込み、通貨の行方を追うトレーダーたちの視線は一瞬たりとも緩まない。円安の恩恵に沸く声と、コスト増や政策・介入への警戒がぶつかり合い、為替レートの一目盛りがそのまま感情の振れ幅になっている。安全資産の金は{$goldVal}前後で不確実性への備えを映し、原油は{$wtiVal}近辺で景気と供給の綱引きを物語る。さらにビットコインは{$btcVal}付近で、リスクを取るか引くかという市場の体温をむき出しのまま刻み、投機筋の熱量と冷え込みをいち早く映し出している。";

    $n1 = $newsList[0]['title'] ?? '主要市場の動向に注目が集まる';
    $n2 = $newsList[1]['title'] ?? '為替と金利のバランスを巡る議論が継続';
    $n3 = $newsList[2]['title'] ?? '企業業績と成長分野への選別投資が進行';
    $n4 = $newsList[3]['title'] ?? '国内外の経済指標と金融当局の姿勢を注視';

    $newsSection = "通信傍受ログが捉えた今日の主要シグナルは、市場の感情を揺さぶる生々しい断片ばかりだ。\n\n"
                 . "第一のシグナルは「{$n1}」。この報せが流れた瞬間、観測スクリーンの向こう側では期待のざわめきと疑念の視線が交差し、参加者の思惑が複雑に絡み合った。ヘッドラインの速報性に心が揺さぶられる者もいれば、その奥にある本音を探ろうと息を潜める者もいる。\n\n"
                 . "第二のシグナルは「{$n2}」。単なる数字の背景にある思惑や次の展開を読む力が問われ、短期筋の素早い反応と中長期勢の冷静な観察がぶつかり合っている。ある艦隊は追い風と見て加速し、別の艦隊は罠や反転を警戒して距離を取る。\n\n"
                 . "第三のシグナルは「{$n3}」。ニュースの行間に潜む温度変化をどう受け止めるかによって、同じ航路を見ていてもまったく違う景色が広がっている。\n\n"
                 . "第四のシグナルは「{$n4}」。不確実性が渦巻く宙域だからこそ、市場全体のムードは一方向に傾ききらず、期待と不安が層をなして流れ続けている。";

    $act1List = [
        "遠い星域の観測船が、東京とニューヨークを結ぶ広大な金融航路の最新テレメトリを受信した。{$theme['lead']} 艦橋のメインスクリーンには「{$theme['focus']}」という重要タグが浮かび上がり、無数の艦影が次の進路を計りながら静まり返っている。計器の光だけが暗闇のブリッジを照らし、市場の息遣いを静かに伝えている。",
        "「第3警戒宙域、市場センサーに新たな波紋を検知。各機、スラスターの出力を整えて進路を確認せよ」。艦長の声がブリッジに響く。{$theme['lead']} いま銀河の市場参加者が最も神経を尖らせているのは、{$theme['focus']}だ。高揚と警戒が入り混じる宇宙の航路で、すべての機体が次の衝撃に備えている。",
        "深宇宙中継局からの朝の観測ログが更新された。{$theme['lead']} 表面上は静かに見える航路の下でも、{$theme['focus']}を軸に巨大な資金と感情の潮流が絶えず入れ替わっている。希望を託す声と、引き際を測る視線が交錯しながら、新しい一日が始まろうとしている。",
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
    $endRollBlock = "<span class=\"sw-center-line\">Economic Indicators &amp; Events</span>\n\n" . implode("\n\n", $endRollLines);

    return $act1List[$styleIdx]
         . "\n\n"
         . $act2
         . "\n\n\n"
         . $endRollBlock
         . "\n\n\n"
         . "<span class=\"sw-center-line\">" . htmlspecialchars($quoteLine, ENT_QUOTES, 'UTF-8') . "</span>";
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
