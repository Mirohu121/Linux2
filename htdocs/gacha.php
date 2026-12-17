<?php
require_once 'db.php';

$userId = 1; // テスト用固定ユーザーID
$drawnCards = []; // 1回でも10連でも配列で統一して扱う
$hasSSR = false;

// カード名に対応する仮アイコン
function getCardIcon(string $name): string {
    return match ($name) {
        '伝説のドラゴン' => '🐉',
        '炎の騎士'       => '🔥',
        '水のエルフ'     => '🧝‍♀️',
        '見習い魔法使い' => '🧙‍♂️',
        'スライム'       => '💧',
        default          => '🃏',
    };
}

// POST送信時に抽選＆保存を実行
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ボタンの value から回数を取得（不正な値は 1 にする）
    $drawCount = (isset($_POST['draw_count']) && $_POST['draw_count'] === '10') ? 10 : 1;

    // 1. 全カードの重み(weight)と情報を取得
    $stmt = $pdo->query('SELECT id, name, rarity, weight FROM cards');
    $cards = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($cards)) {
        $totalWeight = array_sum(array_column($cards, 'weight'));
        $insertStmt = $pdo->prepare(
            'INSERT INTO user_cards (user_id, card_id) VALUES (:user_id, :card_id)'
        );

        // 2. 指定回数（1回 または 10回）だけループして抽選＆保存
        for ($i = 0; $i < $drawCount; $i++) {
            $rand = random_int(1, $totalWeight);
            $current = 0;
            $picked = null;

            foreach ($cards as $card) {
                $current += $card['weight'];
                if ($rand <= $current) {
                    $picked = $card;
                    break;
                }
            }

            if ($picked) {
                $insertStmt->execute([
                    ':user_id' => $userId,
                    ':card_id' => $picked['id'],
                ]);
                $drawnCards[] = $picked;

                if ($picked['rarity'] === 'SSR') {
                    $hasSSR = true;
                }
            }
        }
    }
}

// 3. 所持カード一覧を最新順で取得
$listStmt = $pdo->prepare('
    SELECT uc.id AS user_card_id, c.name, c.rarity, uc.acquired_at
    FROM user_cards uc
    INNER JOIN cards c ON uc.card_id = c.id
    WHERE uc.user_id = :user_id
    ORDER BY uc.id DESC
');
$listStmt->execute([':user_id' => $userId]);
$myCards = $listStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>召喚ガチャ | MySQL Game</title>
    <style>
        /* 全体のダークテーマ */
        :root {
            --bg-main: #0f172a;
            --bg-panel: #1e293b;
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 32px 16px;
            font-family: "Helvetica Neue", Arial, "Hiragino Kaku Gothic ProN", sans-serif;
            background: radial-gradient(circle at top, #1e293b 0%, var(--bg-main) 60%);
            color: var(--text-main);
            min-height: 100vh;
        }
        .container {
            max-width: 960px;
            margin: 0 auto;
        }
        h1 {
            text-align: center;
            font-size: 2rem;
            letter-spacing: 0.08em;
            margin-bottom: 24px;
            text-shadow: 0 0 16px rgba(56, 189, 248, 0.5);
        }

        /* ガチャボタンエリア */
        .gacha-area {
            display: flex;
            justify-content: center;
            gap: 16px;
            flex-wrap: wrap;
            margin-bottom: 36px;
        }
        .gacha-btn {
            padding: 16px 40px;
            font-size: 1.1rem;
            font-weight: bold;
            color: #fff;
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            border: none;
            border-radius: 9999px;
            cursor: pointer;
            box-shadow: 0 8px 24px rgba(139, 92, 246, 0.45);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .gacha-btn-10 {
            background: linear-gradient(135deg, #f59e0b, #ec4899);
            box-shadow: 0 8px 24px rgba(236, 72, 153, 0.45);
        }
        .gacha-btn:hover {
            transform: translateY(-2px) scale(1.03);
            box-shadow: 0 12px 30px rgba(139, 92, 246, 0.65);
        }
        .gacha-btn-10:hover {
            box-shadow: 0 12px 30px rgba(236, 72, 153, 0.7);
        }
        .gacha-btn:active {
            transform: translateY(1px) scale(0.98);
        }

        /* 結果表示パネル */
        .result-section {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin-bottom: 48px;
            padding: 28px 20px;
            background: rgba(30, 41, 59, 0.6);
            border: 1px solid rgba(148, 163, 184, 0.2);
            border-radius: 16px;
        }
        .result-title {
            font-size: 1.15rem;
            font-weight: bold;
            color: var(--text-muted);
            margin: 0 0 20px 0;
        }

        /* カード共通デザイン */
        .card {
            position: relative;
            background: var(--bg-panel);
            border-radius: 14px;
            padding: 16px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: space-between;
            text-align: center;
            overflow: hidden;
            border: 2px solid #475569;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .card:hover {
            transform: translateY(-4px);
        }
        .card-result {
            width: 220px;
            height: 290px;
            padding: 24px;
        }
        .card-rarity {
            font-size: 0.8rem;
            font-weight: 900;
            letter-spacing: 0.1em;
            padding: 4px 12px;
            border-radius: 9999px;
            align-self: flex-start;
        }
        .card-icon {
            font-size: 3.2rem;
            margin: 12px 0;
            filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.4));
        }
        .card-result .card-icon {
            font-size: 5rem;
        }
        .card-name {
            font-size: 1rem;
            font-weight: bold;
            margin: 4px 0;
        }
        .card-result .card-name {
            font-size: 1.25rem;
        }
        .card-meta {
            font-size: 0.72rem;
            color: var(--text-muted);
        }

        /* レアリティ別スタイル：R */
        .rarity-R {
            border-color: #60a5fa;
            background: linear-gradient(160deg, #1e293b 0%, #172554 100%);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.2);
        }
        .rarity-R .card-rarity {
            background: #2563eb;
            color: #fff;
        }

        /* レアリティ別スタイル：SR */
        .rarity-SR {
            border-color: #c084fc;
            background: linear-gradient(160deg, #2e1065 0%, #4c1d95 50%, #1e1b4b 100%);
            box-shadow: 0 0 18px rgba(192, 132, 252, 0.4);
        }
        .rarity-SR .card-rarity {
            background: linear-gradient(135deg, #a855f7, #ec4899);
            color: #fff;
        }

        /* レアリティ別スタイル：SSR（虹・金の発光） */
        .rarity-SSR {
            border-color: #fde047;
            background: linear-gradient(135deg, #422006 0%, #713f12 35%, #581c87 100%);
            box-shadow: 0 0 24px rgba(250, 204, 21, 0.6), 0 0 40px rgba(236, 72, 153, 0.3);
        }
        .rarity-SSR .card-rarity {
            background: linear-gradient(90deg, #facc15, #f472b6, #38bdf8, #facc15);
            background-size: 200% auto;
            color: #0f172a;
            animation: shine 2.5s linear infinite;
        }
        @keyframes shine {
            to { background-position: 200% center; }
        }

        /* 所持一覧グリッド */
        .inventory-header {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            margin-bottom: 16px;
            border-bottom: 1px solid #334155;
            padding-bottom: 8px;
        }
        .inventory-header h2 {
            margin: 0;
            font-size: 1.3rem;
        }
        .inventory-count {
            color: var(--text-muted);
            font-size: 0.9rem;
        }
        .card-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 16px;
        }

        /* === ステップ2 & 3：召喚演出アニメーション === */
        .result-stage {
            perspective: 1000px;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 310px;
            width: 100%;
        }

        /* 10連結果用の5列グリッド */
        .result-grid-10 {
            perspective: 1000px;
            display: grid;
            grid-template-columns: repeat(5, 1fr);
            gap: 14px;
            width: 100%;
        }
        @media (max-width: 768px) {
            .result-grid-10 {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        /* 出現前は透明にしておく（時間差で順番に現れるように） */
        .animate-in {
            opacity: 0;
            transform-style: preserve-3d;
            animation: cardFlipIn 0.65s cubic-bezier(0.22, 1, 0.36, 1) var(--delay, 0s) forwards;
        }

        @keyframes cardFlipIn {
            0% {
                opacity: 0;
                transform: scale(0.5) rotateY(180deg);
            }
            60% {
                opacity: 1;
                transform: scale(1.06) rotateY(-10deg);
            }
            100% {
                opacity: 1;
                transform: scale(1) rotateY(0deg);
            }
        }

        /* SR用：紫のオーラ拡大 */
        .rarity-SR.animate-in {
            animation: cardFlipIn 0.7s cubic-bezier(0.22, 1, 0.36, 1) var(--delay, 0s) forwards,
                       srPulse 1.5s ease-in-out calc(var(--delay, 0s) + 0.7s) infinite;
        }
        @keyframes srPulse {
            0%, 100% { box-shadow: 0 0 18px rgba(192, 132, 252, 0.4); }
            50%      { box-shadow: 0 0 36px rgba(236, 72, 153, 0.85); }
        }

        /* SSR用：画面全体のフラッシュ */
        .ssr-flash {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 9999;
            background: radial-gradient(circle, rgba(255,255,255,0.95) 0%, rgba(250,204,21,0.6) 40%, rgba(236,72,153,0.3) 70%, transparent 100%);
            animation: flashOut 0.9s ease-out forwards;
        }
        @keyframes flashOut {
            0%   { opacity: 0; }
            15%  { opacity: 1; }
            100% { opacity: 0; }
        }

        /* SSR用：カードが震えてから発光 */
        .rarity-SSR.animate-in {
            animation: ssrShakeFlip 0.95s cubic-bezier(0.22, 1, 0.36, 1) var(--delay, 0s) forwards,
                       ssrGlow 1.4s ease-in-out calc(var(--delay, 0s) + 0.95s) infinite;
        }
        @keyframes ssrShakeFlip {
            0%   { opacity: 0; transform: scale(0.3) rotateY(360deg); }
            50%  { opacity: 1; transform: scale(1.12) rotateY(0deg) rotateZ(-3deg); }
            65%  { transform: scale(1.1) rotateZ(3deg); }
            80%  { transform: scale(1.06) rotateZ(-2deg); }
            100% { opacity: 1; transform: scale(1) rotateZ(0deg); }
        }
        @keyframes ssrGlow {
            0%, 100% { box-shadow: 0 0 24px rgba(250, 204, 21, 0.6), 0 0 40px rgba(236, 72, 153, 0.3); }
            50%      { box-shadow: 0 0 44px rgba(250, 204, 21, 1), 0 0 70px rgba(56, 189, 248, 0.8); }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>✨ 召喚ガチャ ✨</h1>

        <form method="POST" class="gacha-area">
            <button type="submit" name="draw_count" value="1" class="gacha-btn">1回引く</button>
            <button type="submit" name="draw_count" value="10" class="gacha-btn gacha-btn-10">🔥 10連引く！</button>
        </form>

        <?php if (!empty($drawnCards)): ?>
            <?php if ($hasSSR): ?>
                <div class="ssr-flash"></div>
            <?php endif; ?>

            <div class="result-section">
                <p class="result-title">
                    <?= $hasSSR ? '🌈 奇跡のSSR当選！！ 🌈' : (count($drawnCards) === 10 ? '10連召喚結果' : '召喚結果') ?>
                </p>

                <?php if (count($drawnCards) === 1): ?>
                    <?php $c = $drawnCards[0]; ?>
                    <div class="result-stage">
                        <div class="card card-result animate-in rarity-<?= htmlspecialchars($c['rarity'], ENT_QUOTES, 'UTF-8') ?>" style="--delay: 0s;">
                            <span class="card-rarity"><?= htmlspecialchars($c['rarity'], ENT_QUOTES, 'UTF-8') ?></span>
                            <div class="card-icon"><?= getCardIcon($c['name']) ?></div>
                            <div>
                                <div class="card-name"><?= htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="result-grid-10">
                        <?php foreach ($drawnCards as $index => $c): ?>
                            <div class="card animate-in rarity-<?= htmlspecialchars($c['rarity'], ENT_QUOTES, 'UTF-8') ?>"
                                 style="--delay: <?= $index * 0.1 ?>s;">
                                <span class="card-rarity"><?= htmlspecialchars($c['rarity'], ENT_QUOTES, 'UTF-8') ?></span>
                                <div class="card-icon"><?= getCardIcon($c['name']) ?></div>
                                <div>
                                    <div class="card-name"><?= htmlspecialchars($c['name'], ENT_QUOTES, 'UTF-8') ?></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="inventory-header">
            <h2>所持カード一覧</h2>
            <span class="inventory-count">合計 <?= count($myCards) ?> 枚</span>
        </div>

        <div class="card-grid">
            <?php foreach ($myCards as $item): ?>
                <div class="card rarity-<?= htmlspecialchars($item['rarity'], ENT_QUOTES, 'UTF-8') ?>">
                    <span class="card-rarity"><?= htmlspecialchars($item['rarity'], ENT_QUOTES, 'UTF-8') ?></span>
                    <div class="card-icon"><?= getCardIcon($item['name']) ?></div>
                    <div>
                        <div class="card-name"><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?></div>
                        <div class="card-meta">ID: #<?= htmlspecialchars((string)$item['user_card_id'], ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</body>
</html>