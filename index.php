<?php
// Start session for login state
session_start();

// Include database connection
require_once 'db_connect.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    // Redirect to login page if not logged in
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];

// Get current date for reset tracking
$today = date('Y-m-d');

// Check if we need to reset (user's last_reset_date is not today)
$stmt = $conn->prepare("SELECT username, plan_amount, last_reset_date FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    // User not found
    session_destroy();
    header("Location: login.php?error=invalid_user");
    exit;
}

$user = $result->fetch_assoc();
$username = $user['username'];
$plan_amount = $user['plan_amount'];
$last_reset_date = $user['last_reset_date'];

// If last_reset_date is not today, reset completed videos
if ($last_reset_date != $today) {
    // Update last_reset_date to today
    $stmt = $conn->prepare("UPDATE users SET last_reset_date = ? WHERE id = ?");
    $stmt->bind_param("si", $today, $user_id);
    $stmt->execute();
    
    // We don't delete old records - they're kept with the old reset_date
    // This allows for historical tracking
}

// Calculate earnings
$earnings_per_day = $plan_amount / 30;
$earnings_per_video = $earnings_per_day / 5;

// Get videos from database
$stmt = $conn->prepare("SELECT id, title, video_url FROM videos ORDER BY id");
$stmt->execute();
$result = $stmt->get_result();

$videos = [];
while ($row = $result->fetch_assoc()) {
    $videos[] = $row;
}

// Get completed videos for today
$stmt = $conn->prepare("SELECT video_id FROM completed_videos WHERE user_id = ? AND reset_date = ?");
$stmt->bind_param("is", $user_id, $today);
$stmt->execute();
$result = $stmt->get_result();

$completed_videos = [];
while ($row = $result->fetch_assoc()) {
    $completed_videos[] = $row['video_id'];
}

$completed_count = count($completed_videos);
$total_videos = count($videos);

// Calculate percentage with proper formatting
$percentage = ($total_videos > 0) ? ($completed_count / $total_videos) * 100 : 0;
$formatted_percentage = number_format($percentage, 0);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Video Tasks</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #2563eb;
            --primary-light: #dbeafe;
            --primary-dark: #1e40af;
            --success: #10b981;
            --success-light: #d1fae5;
            --text-primary: #1e293b;
            --text-secondary: #64748b;
            --background: #f8fafc;
            --card-bg: #ffffff;
            --border: #e2e8f0;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.1), 0 1px 2px rgba(0,0,0,0.06);
            --shadow-md: 0 4px 6px -1px rgba(0,0,0,0.1), 0 2px 4px -1px rgba(0,0,0,0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0,0,0,0.1), 0 4px 6px -2px rgba(0,0,0,0.05);
            --radius: 0.5rem;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            line-height: 1.6;
            color: var(--text-primary);
            background-color: var(--background);
            padding: 2rem;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
        }
        
        .header {
            background-color: var(--card-bg);
            padding: 2rem;
            border-radius: var(--radius);
            box-shadow: var(--shadow-md);
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }
        
        .header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--primary-dark));
        }
        
        .user-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
        }
        
        .welcome {
            font-size: 1rem;
            color: var(--text-secondary);
        }
        
        .logout {
            color: var(--primary);
            text-decoration: none;
            font-size: 0.875rem;
            font-weight: 500;
        }
        
        .logout:hover {
            text-decoration: underline;
        }
        
        .header h1 {
            font-weight: 700;
            font-size: 1.75rem;
            margin-bottom: 1.5rem;
            color: var(--text-primary);
        }
        
        .progress-container {
            margin-bottom: 1rem;
        }
        
        .progress-stats {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.75rem;
        }
        
        .progress-text {
            font-weight: 500;
            color: var(--text-secondary);
            font-size: 0.875rem;
        }
        
        .progress-percentage {
            font-weight: 600;
            color: var(--primary);
        }
        
        .progress-bar {
            height: 8px;
            background-color: var(--border);
            border-radius: 4px;
            overflow: hidden;
        }
        
        .progress {
            height: 100%;
            background: linear-gradient(90deg, var(--primary), var(--primary-dark));
            border-radius: 4px;
            transition: width 0.5s ease;
        }
        
        .video-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .video-container {
            background-color: var(--card-bg);
            border-radius: var(--radius);
            box-shadow: var(--shadow-sm);
            overflow: hidden;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
            height: 100%;
            display: flex;
            flex-direction: column;
        }
        
        .video-container:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
        
        .video-header {
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid var(--border);
        }
        
        .video-title {
            font-size: 1rem;
            font-weight: 600;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .video-number {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            background-color: var(--primary-light);
            color: var(--primary);
            border-radius: 50%;
            font-size: 0.75rem;
            font-weight: 700;
        }
        
        .video-player-wrapper {
            position: relative;
            padding-top: 56.25%; /* 16:9 Aspect Ratio */
            flex-grow: 1;
        }
        
        .video-player {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: #000;
            border: none;
        }
        
        .video-footer {
            padding: 1rem 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background-color: var(--card-bg);
        }
        
        .video-status {
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--text-secondary);
        }
        
        .completed-label {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: var(--success);
            font-weight: 600;
            font-size: 0.875rem;
        }
        
        .completed-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            background-color: var(--success);
            color: white;
            border-radius: 50%;
            font-size: 0.75rem;
        }
        
        .completed {
            position: relative;
        }
        
        .completed::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background-color: var(--success);
        }
        
        .completed .video-header {
            background-color: var(--success-light);
            border-bottom-color: var(--success-light);
        }
        
        .earnings-card {
            background-color: var(--card-bg);
            border-radius: var(--radius);
            box-shadow: var(--shadow-md);
            padding: 2rem;
            margin-top: 2rem;
            position: relative;
            overflow: hidden;
        }
        
        .earnings-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--success), var(--primary));
        }
        
        .earnings-header {
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid var(--border);
        }
        
        .earnings-title {
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--text-primary);
        }
        
        .earnings-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 1.5rem;
        }
        
        .earnings-item {
            padding: 1rem;
            background-color: var(--background);
            border-radius: var(--radius);
        }
        
        .earnings-label {
            font-size: 0.875rem;
            font-weight: 500;
            color: var(--text-secondary);
            margin-bottom: 0.5rem;
        }
        
        .earnings-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-primary);
        }
        
        .earnings-total {
            grid-column: 1 / -1;
            background: linear-gradient(to right, var(--primary-light), var(--success-light));
            padding: 1.25rem;
        }
        
        .earnings-total .earnings-value {
            color: var(--primary-dark);
        }
        
        .reset-info {
            margin-top: 1rem;
            font-size: 0.875rem;
            color: var(--text-secondary);
            text-align: center;
        }
        
        @media (max-width: 768px) {
            body {
                padding: 1rem;
            }
            
            .video-grid {
                grid-template-columns: 1fr;
            }
            
            .earnings-grid {
                grid-template-columns: 1fr 1fr;
            }
        }
        
        @media (max-width: 480px) {
            .earnings-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div class="user-info">
                <div class="welcome">Welcome, <?php echo htmlspecialchars($username); ?></div>
                <a href="logout.php" class="logout">Logout</a>
            </div>
            <h1>Video Tasks</h1>
            <div class="progress-container">
                <div class="progress-stats">
                    <div class="progress-text">Your Progress</div>
                    <div class="progress-percentage"><?php echo $completed_count; ?> of <?php echo $total_videos; ?> videos (<?php echo $formatted_percentage; ?>%)</div>
                </div>
                <div class="progress-bar">
                    <div class="progress" style="width: <?php echo $percentage; ?>%"></div>
                </div>
            </div>
        </div>
        
        <div class="video-grid">
            <?php foreach ($videos as $index => $video): ?>
                <div class="video-container <?php echo in_array($video['id'], $completed_videos) ? 'completed' : ''; ?>" id="video-container-<?php echo $video['id']; ?>">
                    <div class="video-header">
                        <div class="video-title">
                            <span class="video-number"><?php echo $index + 1; ?></span>
                            <?php echo htmlspecialchars($video['title']); ?>
                        </div>
                    </div>
                    <div class="video-player-wrapper">
                        <video class="video-player" id="video-<?php echo $video['id']; ?>" controls data-id="<?php echo $video['id']; ?>">
                            <source src="<?php echo htmlspecialchars($video['video_url']); ?>" type="video/mp4">
                            Your browser does not support the video tag.
                        </video>
                    </div>
                    <div class="video-footer">
                        <div class="video-status">
                            <?php if (in_array($video['id'], $completed_videos)): ?>
                                <div class="completed-label">
                                    <span class="completed-icon">✓</span>
                                    Completed
                                </div>
                            <?php else: ?>
                                Not completed
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <div class="earnings-card">
            <div class="earnings-header">
                <h2 class="earnings-title">Earnings Information</h2>
            </div>
            <div class="earnings-grid">
                <div class="earnings-item">
                    <div class="earnings-label">Your Plan</div>
                    <div class="earnings-value">$<?php echo number_format($plan_amount, 2); ?></div>
                </div>
                <div class="earnings-item">
                    <div class="earnings-label">Daily Earnings</div>
                    <div class="earnings-value">$<?php echo number_format($earnings_per_day, 2); ?></div>
                </div>
                <div class="earnings-item">
                    <div class="earnings-label">Per Video</div>
                    <div class="earnings-value">$<?php echo number_format($earnings_per_video, 2); ?></div>
                </div>
                <div class="earnings-item earnings-total">
                    <div class="earnings-label">Total Earned Today</div>
                    <div class="earnings-value" id="total-earned">$<?php echo number_format($completed_count * $earnings_per_video, 2); ?></div>
                </div>
            </div>
            <div class="reset-info">
                Your progress resets automatically at midnight. Complete all videos daily to maximize earnings.
            </div>
        </div>
    </div>

    <script>
        // Store video completion data
        let completedVideos = <?php echo json_encode($completed_videos); ?>;
        const earningsPerVideo = <?php echo $earnings_per_video; ?>;
        const userId = <?php echo $user_id; ?>;
        
        // Add event listeners to all videos
        document.addEventListener('DOMContentLoaded', function() {
            const videos = document.querySelectorAll('.video-player');
            
            videos.forEach(video => {
                // Mark video as completed when it ends
                video.addEventListener('ended', function() {
                    const videoId = parseInt(this.getAttribute('data-id'));
                    if (!completedVideos.includes(videoId)) {
                        markVideoAsCompleted(videoId);
                    }
                });
            });
        });
        
        // Function to mark video as completed
        function markVideoAsCompleted(videoId) {
            // Send AJAX request to update database
            const xhr = new XMLHttpRequest();
            xhr.open('POST', 'mark_completed.php', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            
            xhr.onload = function() {
                if (this.status === 200) {
                    try {
                        const response = JSON.parse(this.responseText);
                        
                        if (response.success) {
                            // Update UI
                            const container = document.getElementById(`video-container-${videoId}`);
                            container.classList.add('completed');
                            
                            // Update status text
                            const statusElement = container.querySelector('.video-status');
                            statusElement.innerHTML = '<div class="completed-label"><span class="completed-icon">✓</span>Completed</div>';
                            
                            // Add to completed videos array
                            completedVideos.push(videoId);
                            
                            // Update completed count and percentage
                            const completedCountElement = document.querySelector('.progress-percentage');
                            const totalVideos = <?php echo $total_videos; ?>;
                            const percentage = (completedVideos.length / totalVideos) * 100;
                            completedCountElement.textContent = `${completedVideos.length} of ${totalVideos} videos (${Math.round(percentage)}%)`;
                            
                            // Update progress bar
                            document.querySelector('.progress').style.width = `${percentage}%`;
                            
                            // Update earnings
                            const totalEarnedElement = document.getElementById('total-earned');
                            const newEarnings = completedVideos.length * earningsPerVideo;
                            totalEarnedElement.textContent = `$${newEarnings.toFixed(2)}`;
                        } else {
                            console.error('Error marking video as completed:', response.message);
                        }
                    } catch (e) {
                        console.error('Error parsing response:', e, this.responseText);
                    }
                } else {
                    console.error('Request failed with status:', this.status);
                }
            };
            
            xhr.onerror = function() {
                console.error('Request failed');
            };
            
            xhr.send(`video_id=${videoId}`);
        }
    </script>
</body>
</html>