<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

$pdo = get_pdo();

$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT b.*, c.Name AS CategoryName FROM book b JOIN category c ON b.Category_id = c.Category_id WHERE b.Book_id = ?");
$stmt->execute([$id]);
$book = $stmt->fetch();

if (!$book) {
    http_response_code(404);
    $pageTitle = 'Not Found';
    require __DIR__ . '/partials/header.php';
    echo '<div class="alert alert-danger">Book not found.</div>';
    require __DIR__ . '/partials/footer.php';
    exit;
}

$message = isset($_GET['reviewed']) ? 'Review saved. Thank you!' : '';
$error   = '';

// Members may only review books they have borrowed and returned
$has_returned = false;
if (!empty($_SESSION['member_id'])) {
    $stmt = $pdo->prepare("SELECT 1 FROM loan WHERE Book_id = ? AND Member_id = ? AND ReturnDate IS NOT NULL LIMIT 1");
    $stmt->execute([$id, $_SESSION['member_id']]);
    $has_returned = (bool)$stmt->fetch();
}

// Handle hold request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_hold'])) {
    if (empty($_SESSION['member_id'])) {
        redirect('/login.php?next=/book.php?id=' . $id);
    }
    $mid  = $_SESSION['member_id'];
    $stmt = $pdo->prepare("SELECT 1 FROM hold WHERE Book_id = ? AND Member_id = ? AND Status IN ('waiting','ready')
                           UNION SELECT 1 FROM loan WHERE Book_id = ? AND Member_id = ? AND ReturnDate IS NULL");
    $stmt->execute([$id, $mid, $id, $mid]);
    if ((int)$book['CopiesAvailable'] > 0) {
        $error = 'This book is available now, so no hold is needed.';
    } elseif ($stmt->fetch()) {
        $error = 'You already have a hold or an active loan for this book.';
    } else {
        $stmt = $pdo->prepare("INSERT INTO hold (Book_id, Member_id, PlacedAt, Status) VALUES (?, ?, NOW(), 'waiting')");
        $stmt->execute([$id, $mid]);
        $message = 'Hold placed successfully.';
    }
}

// Handle review submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    if (empty($_SESSION['member_id'])) {
        redirect('/login.php?next=/book.php?id=' . $id);
    }
    $mid     = $_SESSION['member_id'];
    $rating  = (int)($_POST['rating'] ?? 3);
    $rating  = max(1, min(5, $rating));
    $comment = trim($_POST['comment'] ?? '');

    if ($has_returned) {
        // One review per member and book; lock the book so two posts cannot both insert
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("SELECT Book_id FROM book WHERE Book_id = ? FOR UPDATE");
        $stmt->execute([$id]);
        $stmt->fetchAll();
        $stmt = $pdo->prepare("SELECT Review_id FROM review WHERE Book_id = ? AND Member_id = ? ORDER BY Review_id DESC LIMIT 1");
        $stmt->execute([$id, $mid]);
        $existing = $stmt->fetchColumn();
        if ($existing) {
            $stmt = $pdo->prepare("UPDATE review SET Rating = ?, Comment = ?, CreatedAt = NOW() WHERE Review_id = ?");
            $stmt->execute([$rating, $comment, $existing]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO review (Book_id, Member_id, Rating, Comment, CreatedAt) VALUES (?, ?, ?, ?, NOW())");
            $stmt->execute([$id, $mid, $rating, $comment]);
        }
        $pdo->commit();
        redirect('/book.php?id=' . $id . '&reviewed=1');
    } else {
        $error = 'You can review a book after you have borrowed and returned it.';
    }
}

// Average rating
$stmt = $pdo->prepare("SELECT AVG(Rating) AS avg_rating, COUNT(*) AS cnt FROM review WHERE Book_id = ?");
$stmt->execute([$id]);
$avg_row    = $stmt->fetch();
$avg_rating = $avg_row['avg_rating'] ? round($avg_row['avg_rating'], 1) : null;

// Reviews
$stmt = $pdo->prepare("SELECT r.*, m.Name AS MemberName FROM review r JOIN member m ON r.Member_id = m.Member_id WHERE r.Book_id = ? ORDER BY r.CreatedAt DESC");
$stmt->execute([$id]);
$reviews = $stmt->fetchAll();

$pageTitle = e($book['Title']) . ' — ' . APP_NAME;
require __DIR__ . '/partials/header.php';
?>

<?php if ($message): ?>
<div class="alert alert-success"><?= e($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>

<div class="row">
    <div class="col-md-8">
        <h2><?= e($book['Title']) ?></h2>
        <p class="lead text-muted"><?= e($book['Author']) ?></p>

        <table class="table table-sm w-auto mb-4">
            <tr><th>Category</th><td><?= e($book['CategoryName']) ?></td></tr>
            <?php if ($book['ISBN']): ?>
            <tr><th>ISBN</th><td><?= e($book['ISBN']) ?></td></tr>
            <?php endif; ?>
            <?php if ($book['Year']): ?>
            <tr><th>Year</th><td><?= e($book['Year']) ?></td></tr>
            <?php endif; ?>
            <tr><th>Copies</th><td><?= e($book['CopiesAvailable']) ?> / <?= e($book['CopiesTotal']) ?> available</td></tr>
            <?php if ($avg_rating): ?>
            <tr><th>Rating</th><td><?= e($avg_rating) ?> / 5 (<?= e($avg_row['cnt']) ?> review<?= $avg_row['cnt'] != 1 ? 's' : '' ?>)</td></tr>
            <?php endif; ?>
        </table>

        <?php if ((int)$book['CopiesAvailable'] === 0 && !empty($_SESSION['member_id'])): ?>
        <form method="post">
            <?= csrf_field() ?>
            <button type="submit" name="place_hold" class="btn btn-warning mb-4">Place a Hold</button>
        </form>
        <?php elseif ((int)$book['CopiesAvailable'] === 0): ?>
        <p><a href="/login.php?next=/book.php?id=<?= e($id) ?>" class="btn btn-warning mb-4">Log in to place a hold</a></p>
        <?php endif; ?>

        <h4>Reviews</h4>
        <?php if (empty($reviews)): ?>
        <p class="text-muted">No reviews yet.</p>
        <?php else: ?>
        <?php foreach ($reviews as $rev): ?>
        <div class="card mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between">
                    <strong><?= e($rev['MemberName']) ?></strong>
                    <span class="text-warning"><?= str_repeat('★', (int)$rev['Rating']) ?><?= str_repeat('☆', 5 - (int)$rev['Rating']) ?></span>
                </div>
                <?php if ($rev['Comment']): ?>
                <p class="mt-2 mb-0"><?= e($rev['Comment']) ?></p>
                <?php endif; ?>
                <small class="text-muted"><?= e($rev['CreatedAt']) ?></small>
            </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($has_returned): ?>
        <div class="card mt-3">
            <div class="card-header">Write a Review</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <div class="mb-3">
                        <label class="form-label">Rating</label>
                        <select class="form-select w-auto" name="rating">
                            <?php for ($i = 5; $i >= 1; $i--): ?>
                            <option value="<?= $i ?>"><?= str_repeat('★', $i) ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Comment (optional)</label>
                        <textarea class="form-control" name="comment" rows="3"></textarea>
                    </div>
                    <button type="submit" name="submit_review" class="btn btn-primary">Submit Review</button>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-header">Availability</div>
            <div class="card-body">
                <?php if ((int)$book['CopiesAvailable'] > 0): ?>
                <p class="text-success fw-bold">Available to borrow</p>
                <?php else: ?>
                <p class="text-danger fw-bold">All copies on loan</p>
                <?php endif; ?>
                <a href="/index.php" class="btn btn-outline-secondary btn-sm">Back to Catalogue</a>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
