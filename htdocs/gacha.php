<?php
// 1. データベース接続ファイルを読み込む
require_once 'db.php';

// 今回はログイン機能を作る前のため、テスト用に「ユーザーID: 1」として扱う
$userId = 1;
$drawnCard = null; // 当たったカードを入れる変数

// 2. 「ガチャを引く」ボタンが押された（POSTリクエストが来た）時の処理
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // マスタテーブルから全カードの情報を取得
    $stmt = $pdo->query('SELECT * FROM cards');
    $cards = $stmt->fetchAll();

    // 全カードの weight（重み）の合計を計算（例: 5 + 20 + 20 + 55 + 100 = 200）
    $totalWeight = array_sum(array_column($cards, 'weight'));

    // 1 〜 合計値 の間で安全な乱数を1つ生成
    $randomNumber = random_int(1, $totalWeight);

    // 重み付け抽選ロジック
    $currentWeight = 0;
    foreach ($cards as $card) {
        $currentWeight += $card['weight'];
        if ($randomNumber <= $currentWeight) {
            $drawnCard = $card;
            break; // 当選が決まったらループを抜ける
        }
    }

    // 3. 当選したカードを user_cards テーブルに保存（INSERT）
    if ($drawnCard) {
        $insertStmt = $pdo->prepare('INSERT INTO user_cards (user_id, card_id) VALUES (:user_id, :card_id)');
        $insertStmt->execute([
            ':user_id' => $userId,
            ':card_id' => $drawnCard['id'],
        ]);
    }
}

// 4. 現在の所持カード一覧を取得（INNER JOIN で cards テーブルの名前やレアリティを結合）
$listSql = '
    SELECT uc.id AS user_card_id, c.name, c.rarity, uc.acquired_at
    FROM user_cards uc
    INNER JOIN cards c ON uc.card_id = c.id
    WHERE uc.user_id = :user_id
    ORDER BY uc.id DESC
';
$listStmt = $pdo->prepare($listSql);
$listStmt->execute([':user_id' => $userId]);
$myCards = $listStmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <title>PHP ガチャシステム学習</title>
    <style>
        body { font-family: sans-serif; max-width: 600px; margin: 20px auto; padding: 0 15px; }
        .result-box { background: #fff8dc; border: 2px solid #ffa500; padding: 15px; margin: 20px 0; border-radius: 8px; }
        .btn-gacha { background: #e60012; color: white; border: none; padding: 12px 24px; font-size: 16px; border-radius: 5px; cursor: pointer; }
        .btn-gacha:hover { background: #c0000f; }
        table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        th, td { border: 1px solid #ccc; padding: 8px; text-align: left; }
        th { background: #f4f4f4; }
    </style>
</head>
<body>
    <h1>カードガチャ（学習用プロトタイプ）</h1>

    <!-- ガチャ実行フォーム -->
    <form method="POST">
        <button type="submit" class="btn-gacha">ガチャを1回引く！</button>
    </form>

    <!-- ガチャ結果の表示 -->
    <?php if ($drawnCard): ?>
        <div class="result-box">
            <h2>🎉 獲得結果 🎉</h2>
            <p>レアリティ: <strong>[<?= htmlspecialchars($drawnCard['rarity'], ENT_QUOTES, 'UTF-8') ?>]</strong></p>
            <p>カード名: <strong><?= htmlspecialchars($drawnCard['name'], ENT_QUOTES, 'UTF-8') ?></strong></p>
        </div>
    <?php endif; ?>

    <!-- 所持カード一覧 -->
    <h2>所持カード一覧（合計: <?= count($myCards) ?>枚）</h2>
    <table>
        <tr>
            <th>所持ID</th>
            <th>レアリティ</th>
            <th>カード名</th>
            <th>獲得日時</th>
        </tr>
        <?php foreach ($myCards as $myCard): ?>
            <tr>
                <td><?= htmlspecialchars($myCard['user_card_id'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($myCard['rarity'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($myCard['name'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars($myCard['acquired_at'], ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>