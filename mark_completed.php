<?php
// Start session
session_start();

// Include database connection
require_once 'db_connect.php';

// Check if request is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit;
}

// Get video ID from POST data
$video_id = isset($_POST['video_id']) ? intval($_POST['video_id']) : 0;

// Validate input
if (!$video_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid video ID']);
    exit;
}

$user_id = $_SESSION['user_id'];
$today = date('Y-m-d');

// Check if video exists
$stmt = $conn->prepare("SELECT id FROM videos WHERE id = ?");
$stmt->bind_param("i", $video_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Video not found']);
    exit;
}

// Check if video is already completed today
$stmt = $conn->prepare("SELECT id FROM completed_videos WHERE user_id = ? AND video_id = ? AND reset_date = ?");
$stmt->bind_param("iis", $user_id, $video_id, $today);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    echo json_encode(['success' => true, 'message' => 'Video already marked as completed']);
    exit;
}

// Get user plan amount
$stmt = $conn->prepare("SELECT plan_amount FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'User not found']);
    exit;
}

$row = $result->fetch_assoc();
$plan_amount = $row['plan_amount'];

// Calculate earnings per video
$earnings_per_day = $plan_amount / 30;
$earnings_per_video = $earnings_per_day / 5;

// Begin transaction
$conn->begin_transaction();

try {
    // Mark video as completed
    $stmt = $conn->prepare("INSERT INTO completed_videos (user_id, video_id, completed_at, reset_date) VALUES (?, ?, NOW(), ?)");
    $stmt->bind_param("iis", $user_id, $video_id, $today);
    $stmt->execute();
    
    // Update user balance
    $stmt = $conn->prepare("UPDATE users SET balance = balance + ? WHERE id = ?");
    $stmt->bind_param("di", $earnings_per_video, $user_id);
    $stmt->execute();
    
    // Commit transaction
    $conn->commit();
    
    // Return success response
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true, 
        'message' => 'Video marked as completed and balance updated',
        'earnings' => $earnings_per_video
    ]);
} catch (Exception $e) {
    // Rollback transaction on error
    $conn->rollback();
    
    // Return error response
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

// Close connection
$conn->close();
?>