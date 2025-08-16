-- Create users table
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    plan_amount DECIMAL(10,2) NOT NULL DEFAULT 10000,
    balance DECIMAL(10,2) NOT NULL DEFAULT 0,
    last_reset_date DATE
);

-- Create videos table
CREATE TABLE videos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    video_url VARCHAR(255) NOT NULL
);

-- Create completed_videos table
CREATE TABLE completed_videos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    video_id INT NOT NULL,
    completed_at DATETIME NOT NULL,
    reset_date DATE NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id),
    UNIQUE KEY unique_completion (user_id, video_id, reset_date)
);

-- Insert sample user (password is 'password123' hashed)
INSERT INTO users (username, password, plan_amount) VALUES 
('demo_user', '$2y$10$8KgMyzZMxZ3o0xvjzIgA7.Zd1L0AzU7AEZb.7dQFnKxVXjCfnq9Vy', 10000);

-- Insert sample videos
INSERT INTO videos (title, video_url) VALUES 
('Introduction to Our Platform', 'videos/intro.mp4'),
('How to Complete Tasks', 'videos/tasks.mp4'),
('Earning Rewards', 'videos/rewards.mp4'),
('Advanced Features', 'videos/advanced.mp4'),
('Tips and Tricks', 'videos/tips.mp4');