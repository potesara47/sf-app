<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

date_default_timezone_set('Asia/Tokyo');

// 朝7:30を日付切り替え基準にする（7:30未満は前日扱い）
$now = new DateTime('now');
$cutoff = new DateTime('today 07:30:00');
if ($now < $cutoff) {
    $now->modify('-1 day');
}
$effectiveDate = $now->format('Y-m-d');

$dataByDate = [
    '2026-12-16' => [
        'date' => '2026-12-16',
        'rollTitle' => 'MORNING MARKET TELEMETRY // 2026-12-16',
        'paragraphs' => [
            '遠い星域の観測船が、東京とニューヨークを結ぶ広大な金融航路の最新テレメトリを受信した。米金利高止まりと為替水準を睨みながら、次の材料に向けた資金の再配分が進んでいる。日米株式の調整と押し目買いの思惑が交錯し、航路の空気は張り詰めている。',
            '日経平均は57,219円（TOPIX 3,865.20）の圏内で上値の重さと押し目買いの思惑が交錯している。高値圏での利益確定売りやポジション調整の影がちらつく一方、下げ渋った局面では次の反発を狙う視線もくすぶっている。',
            '西の星系ニューヨークではNYダウが$47,714、S&P500が6,893.46、ナスダックが23,106.43の水準で推移し、米10年金利（4.83%）の高止まりを睨みながらの神経戦が続いている。',
            '外為・コモディティ・デジタル資産の宙域にも、市場の深層心理がくっきりと映し出されている。ドル円は161.83円付近で日米金利差と政策思惑を織り込み、金（$3,712.0）や原油（$76.25）、ビットコイン（¥7,204,326）もそれぞれの思惑を刻み続けている。'
        ],
        'econHeading' => 'Economic Indicators & Events',
        'events' => [
            'Events 01 // 【日本指標】貿易統計・機械受注・国債入札スケジュール・日銀金融政策関連ヘッドライン',
            'Events 02 // 【米国指標】米雇用統計・米CPI/PCE・米住宅指標・週間石油在庫統計（EIA）',
            'Events 03 // 【相場水準】日経平均 57,219円 / TOPIX 3,865.20 / NYダウ $47,714 / S&P500 6,893.46 / ナスダック 23,106.43',
            'Events 04 // 【為替・金利】ドル円 161.83円 / 米10年金利 4.83% / 日米金利差と当局発言',
            'Events 05 // 【資源・暗号資産】金 $3,712.0 / 原油WTI $76.25 / ビットコイン ¥7,204,326',
            'Events 06 // 【注目イベント】日銀金融政策決定会合・FOMC関連スケジュールと国内外の注目決算・需給動向'
        ],
        'closingLine' => 'Wait and see.',
        'telemetry' => [
            ['label' => 'NIKKEI 225', 'value' => '57,219'],
            ['label' => 'DOW JONES', 'value' => '$47,714'],
            ['label' => 'USD / JPY', 'value' => '161.83'],
            ['label' => 'BITCOIN', 'value' => '¥7,204,326'],
            ['label' => 'US 10Y', 'value' => '4.83%'],
            ['label' => 'GOLD / WTI', 'value' => '$3,712.0 / $76.25']
        ]
    ]
];

$payload = $dataByDate[$effectiveDate] ?? $dataByDate['2026-12-16'];
echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
