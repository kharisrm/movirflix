<?php
// ===================== profile.php =====================
// Halaman profil user

require_once 'config.php';

// Check if user is logged in
if (!isLoggedIn()) {
    header('Location: login.php?redirect=profile.php');
    exit;
}

$currentUser = getCurrentUser($conn);
$myList = getUserFavorites($conn, $_SESSION['user_id']);
$userHistory = getUserHistory($conn, $_SESSION['user_id'], 10);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - MovieFlix</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Arial', sans-serif;
        }
        
        body {
            background-color: #141414;
            color: #fff;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 15px;
        }
        
        header {
            background-color: rgba(0, 0, 0, 0.8);
            padding: 15px 0;
            position: fixed;
            width: 100%;
            z-index: 100;
        }
        
        .navbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .logo {
            font-size: 24px;
            font-weight: bold;
            color: #e50914;
            cursor: pointer;
        }
        
        .logo a {
            color: #e50914;
            text-decoration: none;
        }
        
        .nav-links {
            display: flex;
            gap: 20px;
        }
        
        .nav-links a {
            color: #fff;
            text-decoration: none;
            transition: color 0.3s;
        }
        
        .nav-links a:hover {
            color: #e50914;
        }
        
        .profile-container {
            padding-top: 100px;
            padding-bottom: 60px;
        }
        
        .profile-header {
            display: flex;
            gap: 40px;
            margin-bottom: 50px;
            background: linear-gradient(to bottom, rgba(0,0,0,0.5), transparent);
            padding: 30px;
            border-radius: 8px;
        }
        
        .profile-avatar {
            flex: 0 0 200px;
            text-align: center;
        }
        
        .avatar-circle {
            width: 200px;
            height: 200px;
            border-radius: 50%;
            background-color: #e50914;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 80px;
            font-weight: bold;
            margin: 0 auto 20px;
            border: 4px solid rgba(255,255,255,0.2);
            transition: transform 0.3s;
        }
        
        .avatar-circle:hover {
            transform: scale(1.05);
        }
        
        .profile-info {
            flex: 1;
        }
        
        .profile-name {
            font-size: 36px;
            margin-bottom: 10px;
        }
        
        .profile-username {
            color: #aaa;
            font-size: 18px;
            margin-bottom: 20px;
        }
        
        .profile-badge {
            display: inline-block;
            background-color: #e50914;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 14px;
            margin-bottom: 20px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 20px;
            margin-top: 30px;
        }
        
        .stat-card {
            background-color: rgba(255,255,255,0.05);
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            transition: transform 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            background-color: rgba(229, 9, 20, 0.2);
        }
        
        .stat-value {
            font-size: 32px;
            font-weight: bold;
            color: #e50914;
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: #aaa;
            font-size: 14px;
        }
        
        .profile-details {
            background-color: rgba(255,255,255,0.03);
            padding: 30px;
            border-radius: 8px;
            margin-bottom: 40px;
        }
        
        .detail-row {
            display: flex;
            padding: 15px 0;
            border-bottom: 1px solid #333;
        }
        
        .detail-row:last-child {
            border-bottom: none;
        }
        
        .detail-label {
            flex: 0 0 150px;
            color: #aaa;
        }
        
        .detail-value {
            flex: 1;
            color: #fff;
        }
        
        .section-title {
            font-size: 24px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .section-title i {
            color: #e50914;
        }
        
        .history-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .history-item {
            transition: transform 0.3s;
        }
        
        .history-item:hover {
            transform: translateY(-5px);
        }
        
        .history-poster {
            width: 100%;
            height: 225px;
            border-radius: 8px;
            object-fit: cover;
        }
        
        .history-info {
            margin-top: 10px;
        }
        
        .history-title {
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 5px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .history-date {
            font-size: 12px;
            color: #aaa;
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            margin-top: 30px;
        }
        
        .btn {
            padding: 10px 25px;
            border-radius: 4px;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
            border: none;
            font-size: 16px;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn-primary {
            background-color: #e50914;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #f40612;
            transform: translateY(-2px);
        }
        
        .btn-secondary {
            background-color: rgba(109, 109, 110, 0.7);
            color: white;
        }
        
        .btn-secondary:hover {
            background-color: rgba(109, 109, 110, 0.5);
        }
        
        .empty-state {
            text-align: center;
            padding: 50px;
            color: #aaa;
            font-size: 18px;
        }
        
        @media (max-width: 768px) {
            .profile-header {
                flex-direction: column;
                gap: 20px;
            }
            
            .profile-avatar {
                flex: 1;
            }
            
            .detail-row {
                flex-direction: column;
                gap: 5px;
            }
            
            .detail-label {
                flex: 1;
            }
        }
    </style>
</head>
<body>
    <header>
        <div class="container">
            <div class="navbar">
                <div class="logo"><a href="index.php">MOVIEFLIX</a></div>
                <div class="nav-links">
                    <a href="index.php">Home</a>
                    <a href="index.php?page=movies&type=movie">Movies</a>
                    <a href="index.php?page=tvshows&type=tv">TV Shows</a>
                    <a href="index.php?page=my_list">My List</a>
                    <a href="index.php?page=history">History</a>
                    <a href="profile.php" style="color: #e50914;">Profile</a>
                </div>
            </div>
        </div>
    </header>

    <main class="container profile-container">
        <div class="profile-header">
            <div class="profile-avatar">
                <div class="avatar-circle">
                    <?= strtoupper(substr($currentUser['username'] ?? 'U', 0, 1)) ?>
                </div>
                <div class="profile-badge">
                    <i class="fas fa-check-circle"></i> Active Member
                </div>
            </div>
            
            <div class="profile-info">
                <h1 class="profile-name"><?= htmlspecialchars($currentUser['full_name'] ?: $currentUser['username']) ?></h1>
                <div class="profile-username">@<?= htmlspecialchars($currentUser['username']) ?></div>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-value"><?= count($myList) ?></div>
                        <div class="stat-label">Favorites</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value"><?= count($userHistory) ?></div>
                        <div class="stat-label">Watched</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value">
                            <?php
                            $stmt = $conn->prepare("SELECT COUNT(*) FROM user_ratings WHERE user_id = ?");
                            $stmt->execute([$_SESSION['user_id']]);
                            $ratingCount = $stmt->fetchColumn();
                            echo $ratingCount;
                            ?>
                        </div>
                        <div class="stat-label">Reviews</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value">
                            <?php
                            $memberSince = new DateTime($currentUser['created_at']);
                            $now = new DateTime();
                            $diff = $memberSince->diff($now);
                            echo $diff->days;
                            ?>
                        </div>
                        <div class="stat-label">Days Active</div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="profile-details">
            <h2 class="section-title"><i class="fas fa-user-circle"></i> Account Information</h2>
            
            <div class="detail-row">
                <div class="detail-label">Username</div>
                <div class="detail-value"><?= htmlspecialchars($currentUser['username']) ?></div>
            </div>
            
            <div class="detail-row">
                <div class="detail-label">Email</div>
                <div class="detail-value"><?= htmlspecialchars($currentUser['email']) ?></div>
            </div>
            
            <div class="detail-row">
                <div class="detail-label">Full Name</div>
                <div class="detail-value"><?= htmlspecialchars($currentUser['full_name'] ?: 'Not set') ?></div>
            </div>
            
            <div class="detail-row">
                <div class="detail-label">Member Since</div>
                <div class="detail-value"><?= date('F j, Y', strtotime($currentUser['created_at'])) ?></div>
            </div>
            
            <div class="detail-row">
                <div class="detail-label">Last Login</div>
                <div class="detail-value"><?= $currentUser['last_login'] ? date('F j, Y H:i', strtotime($currentUser['last_login'])) : 'First login' ?></div>
            </div>
            
            <div class="action-buttons">
                <a href="index.php?page=my_list" class="btn btn-primary">
                    <i class="fas fa-list"></i> View My List
                </a>
                <a href="index.php?page=history" class="btn btn-secondary">
                    <i class="fas fa-history"></i> View History
                </a>
                <a href="logout.php" class="btn btn-secondary" onclick="return confirm('Are you sure you want to logout?')">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
        
        <?php if (!empty($userHistory)): ?>
        <div style="margin-top: 40px;">
            <h2 class="section-title"><i class="fas fa-clock"></i> Recently Watched</h2>
            <div class="history-grid">
                <?php foreach (array_slice($userHistory, 0, 6) as $history): ?>
                    <div class="history-item">
                        <a href="index.php?page=detail&id=<?= $history['movie_id'] ?>&type=movie">
                            <img src="<?= $history['poster_path'] ? "https://image.tmdb.org/t/p/w500{$history['poster_path']}" : 'assets/img/no-poster.jpg' ?>" 
                                 alt="<?= htmlspecialchars($history['movie_title'] ?? '') ?>" 
                                 class="history-poster">
                        </a>
                        <div class="history-info">
                            <div class="history-title"><?= htmlspecialchars($history['movie_title'] ?? '') ?></div>
                            <div class="history-date"><?= date('M d, Y', strtotime($history['watched_at'])) ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </main>
</body>
</html>