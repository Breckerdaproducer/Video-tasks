<?php
// Start session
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
            --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.1), 0 1px 2px rgba(0, 0, 0, 0.06);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --radius: 0.5rem;
            --transition-normal: all 0.3s ease;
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
            animation: fadeIn 0.5s ease-in-out;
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
            transition: var(--transition-normal);
        }

        .logout:hover {
            text-decoration: underline;
            opacity: 0.9;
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
            transition: width 0.8s cubic-bezier(0.16, 1, 0.3, 1);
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
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            height: 100%;
            display: flex;
            flex-direction: column;
            position: relative;
            animation: fadeIn 0.5s ease-in-out;
            animation-fill-mode: both;
            animation-delay: calc(0.1s * var(--animation-order, 0));
        }

        .video-container:hover {
            transform: translateY(-4px);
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
            padding-top: 56.25%;
            /* 16:9 Aspect Ratio */
            flex-grow: 1;
            background-color: #000;
            overflow: hidden;
        }

        .video-thumbnail {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: opacity 0.3s ease;
            z-index: 1;
        }

        .video-player {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: #000;
            border: none;
            z-index: 2;
        }

        .video-controls {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            background: linear-gradient(to top, rgba(0, 0, 0, 0.7), rgba(0, 0, 0, 0));
            padding: 20px 10px 10px;
            display: flex;
            flex-direction: column;
            align-items: center;
            z-index: 10;
            transition: opacity 0.3s ease;
        }

        .video-progress {
            width: 90%;
            height: 4px;
            background-color: rgba(255, 255, 255, 0.3);
            border-radius: 2px;
            margin-bottom: 10px;
            position: relative;
            overflow: hidden;
        }

        .video-progress-bar {
            position: absolute;
            top: 0;
            left: 0;
            height: 100%;
            background-color: var(--primary);
            width: 0%;
            transition: width 0.1s linear;
        }

        .video-controls-buttons {
            display: flex;
            justify-content: center;
            width: 100%;
        }

        .play-pause-btn {
            background-color: var(--primary);
            color: white;
            border: none;
            border-radius: 4px;
            padding: 8px 16px;
            font-size: 0.875rem;
            font-weight: 500;
            cursor: pointer;
            transition: background-color 0.2s ease, transform 0.1s ease;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .play-pause-btn:hover {
            background-color: var(--primary-dark);
        }

        .play-pause-btn:active {
            transform: scale(0.97);
        }

        .play-icon,
        .pause-icon {
            width: 14px;
            height: 14px;
            display: inline-block;
            position: relative;
        }

        .play-icon::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            border-top: 7px solid transparent;
            border-bottom: 7px solid transparent;
            border-left: 10px solid white;
        }

        .pause-icon::before,
        .pause-icon::after {
            content: '';
            position: absolute;
            top: 0;
            width: 4px;
            height: 14px;
            background-color: white;
            border-radius: 1px;
        }

        .pause-icon::before {
            left: 2px;
        }

        .pause-icon::after {
            right: 2px;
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
            z-index: 5;
        }

        .completed .video-header {
            background-color: var(--success-light);
            border-bottom-color: var(--success-light);
        }

        .watermark {
            position: absolute;
            top: 10px;
            right: 10px;
            font-size: 0.75rem;
            color: rgba(255, 255, 255, 0.5);
            font-weight: 500;
            z-index: 3;
            pointer-events: none;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.5);
        }

        .earnings-card {
            background-color: var(--card-bg);
            border-radius: var(--radius);
            box-shadow: var(--shadow-md);
            padding: 2rem;
            margin-top: 2rem;
            position: relative;
            overflow: hidden;
            animation: fadeIn 0.5s ease-in-out;
            animation-delay: 0.3s;
            animation-fill-mode: both;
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
            transition: transform 0.3s ease;
        }

        .earnings-item:hover {
            transform: translateY(-2px);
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

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes pulse {
            0% {
                transform: scale(1);
            }

            50% {
                transform: scale(1.05);
            }

            100% {
                transform: scale(1);
            }
        }

        .pulse {
            animation: pulse 1s ease-in-out;
        }

        @media (max-width: 768px) {
            body {
                padding: 1rem;
            }

            .video-grid {
                grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            }

            .earnings-grid {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 480px) {
            .video-grid {
                grid-template-columns: 1fr;
            }

            .earnings-grid {
                grid-template-columns: 1fr;
            }

            .header {
                padding: 1.5rem;
            }

            .earnings-card {
                padding: 1.5rem;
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
                    <div class="progress-percentage"><?php echo $completed_count; ?> of <?php echo $total_videos; ?>
                        videos (<?php echo $formatted_percentage; ?>%)</div>
                </div>
                <div class="progress-bar">
                    <div class="progress" style="width: <?php echo $percentage; ?>%"></div>
                </div>
            </div>
        </div>

        <div class="video-grid">
            <?php foreach ($videos as $index => $video): ?>
                <?php
                $is_completed = in_array($video['id'], $completed_videos);
                $video_container_class = $is_completed ? 'video-container completed' : 'video-container';
                // Generate thumbnail URL from video URL
                $thumbnail_url = str_replace('.mp4', '-thumb.jpg', $video['video_url']);
                // Fallback to a placeholder if needed
                $thumbnail_url = file_exists($thumbnail_url) ? $thumbnail_url : 'images/video-placeholder.jpg';
                ?>
                <div class="<?php echo $video_container_class; ?>" id="video-container-<?php echo $video['id']; ?>"
                    style="--animation-order: <?php echo $index; ?>">
                    <div class="video-header">
                        <div class="video-title">
                            <span class="video-number"><?php echo $index + 1; ?></span>
                            <?php echo htmlspecialchars($video['title']); ?>
                        </div>
                    </div>
                    <div class="video-player-wrapper">
                        <img src="<?php echo htmlspecialchars($thumbnail_url); ?>"
                            alt="<?php echo htmlspecialchars($video['title']); ?> thumbnail" class="video-thumbnail"
                            id="thumbnail-<?php echo $video['id']; ?>">
                        <video class="video-player" id="video-<?php echo $video['id']; ?>"
                            data-id="<?php echo $video['id']; ?>" disablePictureInPicture>
                            <source src="<?php echo htmlspecialchars($video['video_url']); ?>" type="video/mp4">
                            Your browser does not support the video tag.
                        </video>
                        <div class="watermark">VideoTasks</div>
                        <div class="video-controls" id="controls-<?php echo $video['id']; ?>">
                            <div class="video-progress">
                                <div class="video-progress-bar" id="progress-<?php echo $video['id']; ?>"></div>
                            </div>
                            <div class="video-controls-buttons">
                                <button class="play-pause-btn" data-video-id="<?php echo $video['id']; ?>">
                                    <span class="play-icon"></span> Play
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="video-footer">
                        <div class="video-status">
                            <?php if ($is_completed): ?>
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
                    <div class="earnings-value"><?php echo number_format($plan_amount, 2); ?> CFA</div>
                </div>
                <div class="earnings-item">
                    <div class="earnings-label">Daily Earnings</div>
                    <div class="earnings-value"><?php echo number_format($earnings_per_day, 2); ?> CFA</div>
                </div>
                <div class="earnings-item">
                    <div class="earnings-label">Per Video</div>
                    <div class="earnings-value"><?php echo number_format($earnings_per_video, 2); ?> CFA</div>
                </div>
                <div class="earnings-item earnings-total">
                    <div class="earnings-label">Total Earned Today</div>
                    <div class="earnings-value" id="total-earned">
                        <?php echo number_format($completed_count * $earnings_per_video, 2); ?> CFA
                    </div>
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
        let currentlyPlaying = null;

        // Add event listeners to all videos
        document.addEventListener('DOMContentLoaded', function () {
            const videos = document.querySelectorAll('.video-player');
            const playPauseButtons = document.querySelectorAll('.play-pause-btn');
            const thumbnails = document.querySelectorAll('.video-thumbnail');

            // Disable default controls on all videos
            videos.forEach(video => {
                // Explicitly remove controls attribute
                video.removeAttribute('controls');

                // Update progress bar during playback
                video.addEventListener('timeupdate', function () {
                    if (!this.seeking) {
                        // Store the current time only if not seeking
                        this.dataset.lastTime = this.currentTime;

                        // Update progress bar
                        const videoId = this.getAttribute('data-id');
                        const progressBar = document.getElementById(`progress-${videoId}`);
                        const percentage = (this.currentTime / this.duration) * 100;
                        progressBar.style.width = `${percentage}%`;
                    }
                });

                // Prevent seeking by disabling it
                video.addEventListener('seeking', function () {
                    // Reset to the stored time if trying to seek forward
                    if (this.currentTime > parseFloat(this.dataset.lastTime || 0) + 1) {
                        console.log('Preventing seek forward');
                        this.currentTime = parseFloat(this.dataset.lastTime || 0);
                    }
                });

                // Mark video as completed when it ends
                video.addEventListener('ended', function () {
                    const videoId = parseInt(this.getAttribute('data-id'));
                    if (!completedVideos.includes(videoId)) {
                        markVideoAsCompleted(videoId);
                    }

                    // Reset play button text and icon
                    const button = document.querySelector(`.play-pause-btn[data-video-id="${videoId}"]`);
                    if (button) {
                        button.innerHTML = '<span class="play-icon"></span> Play';
                    }

                    // Show thumbnail again
                    const thumbnail = document.getElementById(`thumbnail-${videoId}`);
                    if (thumbnail) {
                        thumbnail.style.opacity = '1';
                    }

                    currentlyPlaying = null;
                });
            });

            // Add click event listeners to play/pause buttons
            playPauseButtons.forEach(button => {
                button.addEventListener('click', function () {
                    const videoId = this.getAttribute('data-video-id');
                    const video = document.getElementById(`video-${videoId}`);
                    const thumbnail = document.getElementById(`thumbnail-${videoId}`);

                    if (video.paused) {
                        // If another video is playing, pause it first
                        if (currentlyPlaying && currentlyPlaying !== video) {
                            currentlyPlaying.pause();
                            const otherVideoId = currentlyPlaying.getAttribute('data-id');
                            const otherButton = document.querySelector(`.play-pause-btn[data-video-id="${otherVideoId}"]`);
                            const otherThumbnail = document.getElementById(`thumbnail-${otherVideoId}`);

                            if (otherButton) {
                                otherButton.innerHTML = '<span class="play-icon"></span> Play';
                            }

                            if (otherThumbnail) {
                                otherThumbnail.style.opacity = '1';
                            }
                        }

                        // Play this video
                        video.play();
                        this.innerHTML = '<span class="pause-icon"></span> Pause';
                        currentlyPlaying = video;

                        // Hide thumbnail
                        if (thumbnail) {
                            thumbnail.style.opacity = '0';
                        }
                    } else {
                        // Pause this video
                        video.pause();
                        this.innerHTML = '<span class="play-icon"></span> Play';

                        if (currentlyPlaying === video) {
                            currentlyPlaying = null;
                        }

                        // Show thumbnail
                        if (thumbnail) {
                            thumbnail.style.opacity = '1';
                        }
                    }
                });
            });

            // Add hover effects for controls
            const videoContainers = document.querySelectorAll('.video-container');
            videoContainers.forEach(container => {
                const videoId = container.id.replace('video-container-', '');
                const controls = document.getElementById(`controls-${videoId}`);

                container.addEventListener('mouseenter', function () {
                    if (controls) {
                        controls.style.opacity = '1';
                    }
                });

                container.addEventListener('mouseleave', function () {
                    if (controls && currentlyPlaying && currentlyPlaying.getAttribute('data-id') !== videoId) {
                        controls.style.opacity = '0.7';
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

            xhr.onload = function () {
                if (this.status === 200) {
                    try {
                        const response = JSON.parse(this.responseText);

                        if (response.success) {
                            // Update UI
                            const container = document.getElementById(`video-container-${videoId}`);
                            container.classList.add('completed');
                            container.classList.add('pulse');

                            // Remove pulse animation after it completes
                            setTimeout(() => {
                                container.classList.remove('pulse');
                            }, 1000);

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

                            // Update progress bar - FIXED: using correct selector
                            document.querySelector('.progress').style.width = `${percentage}%`;

                            // Update earnings with animation
                            const totalEarnedElement = document.getElementById('total-earned');
                            const newEarnings = completedVideos.length * earningsPerVideo;
                            totalEarnedElement.textContent = `$${newEarnings.toFixed(2)}`;
                            totalEarnedElement.classList.add('pulse');

                            // Remove pulse animation after it completes
                            setTimeout(() => {
                                totalEarnedElement.classList.remove('pulse');
                            }, 1000);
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

            xhr.onerror = function () {
                console.error('Request failed');
            };

            xhr.send(`video_id=${videoId}`);
        }
    </script>
</body>

</html>