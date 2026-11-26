<?php
header('Content-Type: application/json; charset=utf-8');

// 1. Memcached 接続
$memcached = new Memcached();
$memcached->addServer('memcached', 11211);

// 2. DB接続（環境に合わせてユーザー・パスワードを変更してください）
$pdo = new PDO('mysql:host=mysql;dbname=test_db;charset=utf8mb4', 'root', 'root', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

// 3. マスターデータをMemcachedから取得（なければDBから取得して60秒キャッシュ）
$items = $memcached->get('gacha_master_items');
if (!$items) {
    $stmt = $pdo->query("SELECT id, name, rarity, weight FROM gacha_items");
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $memcached->set('gacha_master_items', $items, 60);
}

// ==========================================
// 設定値（テスト用に天井を50回に設定）
// ==========================================
$PITY_LIMIT = 50;
$pityKey = 'gacha_pity_count'; // 本来はユーザーIDごとに分ける（例: gacha_pity_user_1）

// Memcachedから現在の天井カウントを取得（未設定なら0）
$pityCount = (int)$memcached->get($pityKey);

// 抽選回数（1回 or 10連）
$count = isset($_POST['count']) && (int)$_POST['count'] === 10 ? 10 : 1;

// レアリティ別のアイテムリストを事前作成
$srOrHigherItems = array_values(array_filter($items, function ($item) {
    return in_array($item['rarity'], ['SR', 'SSR'], true);
}));
$ssrItems = array_values(array_filter($items, function ($item) {
    return $item['rarity'] === 'SSR';
}));

/**
 * 重み付け抽選を行うヘルパー関数
 */
function drawFromPool(array $pool): array {
    $totalWeight = array_sum(array_column($pool, 'weight'));
    $rand = random_int(1, $totalWeight);
    $current = 0;

    foreach ($pool as $item) {
        $current += (int)$item['weight'];
        if ($rand <= $current) {
            return $item;
        }
    }
    return $pool[0];
}

$results = [];
$hasSrOrHigherInMulti = false; // 10連中にSR以上が出たかのフラグ
$insertStmt = $pdo->prepare("INSERT INTO gacha_logs (item_id) VALUES (:item_id)");

// ==========================================
// 4. 抽選ループ
// ==========================================
for ($i = 0; $i < $count; $i++) {
    $pityCount++;
    $triggerType = 'normal'; // normal / sr_guaranteed / pity_ssr

    // ① 天井判定（指定回数に到達したらSSR確定）
    if ($pityCount >= $PITY_LIMIT && !empty($ssrItems)) {
        $selected = drawFromPool($ssrItems);
        $triggerType = 'pity_ssr';
    }
    // ② 10連の10枠目（$i === 9）かつ、ここまでSR以上が0個ならSR以上確定
    elseif ($count === 10 && $i === 9 && !$hasSrOrHigherInMulti && !empty($srOrHigherItems)) {
        $selected = drawFromPool($srOrHigherItems);
        $triggerType = 'sr_guaranteed';
    }
    // ③ 通常抽選
    else {
        $selected = drawFromPool($items);
    }

    // SR以上が出たか記録
    if (in_array($selected['rarity'], ['SR', 'SSR'], true)) {
        $hasSrOrHigherInMulti = true;
    }

    // SSRを引いたら天井カウントをリセット
    if ($selected['rarity'] === 'SSR') {
        $pityCount = 0;
    }

    $results[] = [
        'id'           => $selected['id'],
        'name'         => $selected['name'],
        'rarity'       => $selected['rarity'],
        'trigger_type' => $triggerType // フロント側で演出を変えるための目印
    ];

    // 履歴テーブルへ保存
    $insertStmt->execute([':item_id' => $selected['id']]);
}

// 更新された天井カウントをMemcachedに保存（有効期限なし=0）
$memcached->set($pityKey, $pityCount, 0);

echo json_encode([
    'status'         => 'success',
    'pity_count'     => $pityCount,
    'pity_limit'     => $PITY_LIMIT,
    'remaining_pity' => $PITY_LIMIT - $pityCount,
    'results'        => $results
]);