<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Please log in to delete comments.']);
    exit;
}

require_once __DIR__ . '/includes/db_setup.php';
require_once __DIR__ . '/includes/shop.php';

if (!sf_check_csrf()) {
    echo json_encode(['success' => false, 'message' => 'Your session expired. Please try again.']);
    exit;
}

$commentId = (int) ($_POST['comment_id'] ?? 0);
$userId    = (int) $_SESSION['user_id'];

if ($commentId <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid comment ID.']);
    exit;
}

// Fetch the comment to check ownership and permissions
$stmt = $conn->prepare("SELECT c.id, c.user_id, c.listing_id, l.seller_id
                        FROM listing_comments c
                        JOIN listings l ON l.id = c.listing_id
                        WHERE c.id = ?");
$stmt->bind_param("i", $commentId);
$stmt->execute();
$comment = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$comment) {
    echo json_encode(['success' => false, 'message' => 'Comment not found.']);
    exit;
}

$isAuthor = (int) $comment['user_id'] === $userId;
$isOwner  = (int) $comment['seller_id'] === $userId;

if (!$isAuthor && !$isOwner) {
    echo json_encode(['success' => false, 'message' => 'You do not have permission to delete this comment.']);
    exit;
}

// Delete comment (ON DELETE CASCADE in DB handles child replies if it's a parent question)
$delStmt = $conn->prepare("DELETE FROM listing_comments WHERE id = ?");
$delStmt->bind_param("i", $commentId);
$delStmt->execute();
$deleted = $delStmt->affected_rows > 0;
$delStmt->close();

if ($deleted) {
    echo json_encode(['success' => true, 'message' => 'Comment deleted successfully.']);
} else {
    echo json_encode(['success' => false, 'message' => 'Could not delete the comment.']);
}
