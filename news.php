<?php
// 文字化け防止とアプリ側からのデータ受け取り許可設定
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// 保存する一時ファイル名と、保存時間（3600秒＝1時間）
$cacheFile = __DIR__ . '/news_cache.json';
$cacheTime = 3600;

// 1時間以内に取得したデータが残っていれば、それをすぐ返す（サーバー負荷防止）
if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < $cacheTime)) {
    echo file_get_contents($cacheFile);
    exit;
}

// 無料でニュースを取得する先（Googleニュースのビジネス・金融＋話題系）
$rssUrls = [
    'https://news.google.com/rss/headlines/section/topic/BUSINESS?hl=ja&gl=JP&ceid=JP:ja',
    'https://news.google.com/rss/search?q=%E6%A0%AA%E4%BE%A1+OR+%E7%82%BA%E6%9B%BF+OR+%E3%83%93%E3%83%83%E3%83%88%E3%82%B3%E3%82%A4%E3%83%B3+when:1d&hl=ja&gl=JP&ceid=JP:ja'
];

$newsList = [];

// ニュースを取得して整理する
foreach ($rssUrls as $url) {
    $xmlString = @file_get_contents($url);
    if ($xmlString !== false) {
        $xml = @simplexml_load_string($xmlString);
        if ($xml && isset($xml->channel->item)) {
            foreach ($xml->channel->item as $item) {
                $title = (string)$item->title;
                // ニュース元の媒体名（「 - 〇〇新聞」など）を後ろからカットして見やすくする
                $title = preg_replace('/\s-\s[^-]+$/u', '', $title);
                if (!in_array($title, $newsList) && mb_strlen($title) > 5) {
                    $newsList[] = $title;
                }
                // 最大12件まで集まったら終了
                if (count($newsList) >= 12) {
                    break 2;
                }
            }
        }
    }
}

// もし通信エラー等で1件も取れなかった場合の予備メッセージ
if (empty($newsList)) {
    $newsList = [
        '世界の金融市場は新たな局面に突入。投資家たちは次のトレンドを注視している。',
        'テクノロジーセクターの動向が市場全体のセンチメントを左右する展開に。',
        '為替市場では主要通貨のボラティリティが意識され、慎重な取引が続く。'
    ];
}

// 結果をまとめて保存＆出力する
$result = json_encode([
    'updated_at' => date('Y-m-d H:i:s'),
    'news' => $newsList
], JSON_UNESCAPED_UNICODE);

@file_put_contents($cacheFile, $result);
echo $result;