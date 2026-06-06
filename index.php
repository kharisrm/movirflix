<?php
session_start();
require_once 'config.php';

// ===================== CEK LOGIN =====================
// Jika user belum login, tampilkan halaman login
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] <= 0) {
    $show_login = true;
    
    // Handle login form submission
    $login_error = '';
    if (isset($_POST['login_submit'])) {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']);
        
        if (empty($username) || empty($password)) {
            $login_error = 'Please fill in all fields';
        } else {
            $result = loginUser($conn, $username, $password, $remember);
            if ($result['success']) {
                // Refresh halaman setelah login sukses
                header('Location: index.php');
                exit;
            } else {
                $login_error = $result['error'];
            }
        }
    }
} else {
    $show_login = false;
    
    // ===================== TMDB API CONFIG =====================
    $tmdb_api_key = 'c353cece26bf3d78bd0673266dbd9c08';
    $tmdb_base_url = 'https://api.themoviedb.org/3';
    
    // ===================== STREAMING SOURCES =====================
    $streaming_sources = [
        'vidsrc' => [
            'name' => 'VidSrc',
            'url' => 'https://vidsrc.xyz/embed/movie/{id}',
            'tv_url' => 'https://vidsrc.xyz/embed/tv/{id}/{season}/{episode}',
            'quality' => ['1080p', '720p', '480p'],
            'embed' => true
        ],
        '2embed' => [
            'name' => '2Embed',
            'url' => 'https://www.2embed.cc/embed/{id}',
            'tv_url' => 'https://www.2embed.cc/embedtv/{id}&s={season}&e={episode}',
            'quality' => ['1080p', '720p'],
            'embed' => true
        ],
        'vidsrcme' => [
            'name' => 'VidSrc.me',
            'url' => 'https://vidsrc.me/embed/movie/{id}',
            'tv_url' => 'https://vidsrc.me/embed/tv/{id}/{season}/{episode}',
            'quality' => ['1080p', '720p', '480p'],
            'embed' => true
        ],
        'superembed' => [
            'name' => 'SuperEmbed',
            'url' => 'https://multiembed.mov/directstream.php?video_id={id}&tmdb=1',
            'tv_url' => 'https://multiembed.mov/directstream.php?video_id={id}&tmdb=1&s={season}&e={episode}',
            'quality' => ['1080p', '720p'],
            'embed' => true
        ],
        'vidsrcpro' => [
            'name' => 'VidSrc Pro',
            'url' => 'https://vidsrc.pro/embed/movie/{id}',
            'tv_url' => 'https://vidsrc.pro/embed/tv/{id}/{season}/{episode}',
            'quality' => ['1080p', '720p'],
            'embed' => true
        ]
    ];
    
    // ===================== CORE FUNCTIONS =====================
    function getTMDBData($endpoint, $params = []) {
        global $tmdb_api_key, $tmdb_base_url;
        $url = $tmdb_base_url . $endpoint . '?api_key=' . $tmdb_api_key . '&language=en-US&' . http_build_query($params);
        
        // Add caching to reduce API calls
        $cache_file = sys_get_temp_dir() . '/tmdb_' . md5($url) . '.cache';
        if (file_exists($cache_file) && (time() - filemtime($cache_file) < 3600)) {
            return json_decode(file_get_contents($cache_file), true);
        }
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        
        $json = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($json === FALSE || $httpCode !== 200) {
            return ['error' => 'Failed to fetch data from TMDB'];
        }
        
        file_put_contents($cache_file, $json);
        return json_decode($json, true);
    }
    
    function getPosterUrl($path, $size = 'w500') {
        return $path ? "https://image.tmdb.org/t/p/$size$path" : 'assets/img/no-poster.jpg';
    }
    
    function getBackdropUrl($path, $size = 'original') {
        return $path ? "https://image.tmdb.org/t/p/$size$path" : 'assets/img/no-backdrop.jpg';
    }
    
    // ===================== STREAMING FUNCTIONS =====================
    function getStreamingLinks($movie_id, $type = 'movie', $season = 1, $episode = 1) {
        global $streaming_sources;
        $links = [];
        
        foreach ($streaming_sources as $key => $source) {
            if ($type === 'movie') {
                $url = str_replace('{id}', $movie_id, $source['url']);
            } else {
                $url = str_replace('{id}', $movie_id, $source['tv_url']);
                $url = str_replace('{season}', $season, $url);
                $url = str_replace('{episode}', $episode, $url);
            }
            
            $links[$key] = [
                'name' => $source['name'],
                'url' => $url,
                'quality' => $source['quality'][0],
                'embed' => $source['embed'],
                'server' => $key
            ];
        }
        
        return $links;
    }
    
    // ===================== USER DATA FUNCTIONS =====================
    $myList = getUserFavorites($conn, $_SESSION['user_id']);
    $userHistory = getUserHistory($conn, $_SESSION['user_id'], 10);
    
    // ===================== PAGE LOGIC =====================
    $page = isset($_GET['page']) ? $_GET['page'] : 'home';
    $movie_id = isset($_GET['id']) ? filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) : null;
    $media_type = isset($_GET['type']) ? $_GET['type'] : 'movie';
    $season = isset($_GET['season']) ? (int)$_GET['season'] : 1;
    $episode = isset($_GET['episode']) ? (int)$_GET['episode'] : 1;
    
    // Get current user data
    $currentUser = getCurrentUser($conn);
}

// ===================== HANDLE POST REQUESTS =====================
// Handle Add to Favorites
if (isset($_GET['add_to_list']) && !$show_login) {
    $movie_id = filter_input(INPUT_GET, 'movie_id', FILTER_VALIDATE_INT);
    $current_page = $_GET['page'] ?? 'home';
    $query_params = $_GET;
    
    if ($movie_id) {
        $result = addToFavorites($conn, $_SESSION['user_id'], $movie_id);
        if ($result) {
            $_SESSION['message'] = "Movie added to your list!";
        } else {
            $_SESSION['error'] = "Failed to add to list";
        }
    }
    
    // Hapus parameter add_to_list dan movie_id dari URL
    unset($query_params['add_to_list']);
    unset($query_params['movie_id']);
    $redirect_url = 'index.php?' . http_build_query($query_params);
    header('Location: ' . $redirect_url);
    exit;
}

// Handle Remove from Favorites
if (isset($_GET['remove_from_list']) && !$show_login) {
    $movie_id = filter_input(INPUT_GET, 'remove_from_list', FILTER_VALIDATE_INT);
    $query_params = $_GET;
    
    if ($movie_id) {
        $result = removeFromFavorites($conn, $_SESSION['user_id'], $movie_id);
        if ($result) {
            $_SESSION['message'] = "Movie removed from your list!";
        } else {
            $_SESSION['error'] = "Failed to remove from list";
        }
    }
    
    // Hapus parameter remove_from_list dari URL
    unset($query_params['remove_from_list']);
    $redirect_url = 'index.php?' . http_build_query($query_params);
    header('Location: ' . $redirect_url);
    exit;
}

// Handle Rating Submission
if (isset($_POST['submit_rating']) && !$show_login) {
    $movie_id = filter_input(INPUT_POST, 'movie_id', FILTER_VALIDATE_INT);
    $rating = filter_input(INPUT_POST, 'rating', FILTER_VALIDATE_INT);
    $review = trim($_POST['review'] ?? '');
    $type = $_POST['type'] ?? 'movie';
    
    if ($movie_id && $rating >= 1 && $rating <= 5) {
        $result = saveRating($conn, $_SESSION['user_id'], $movie_id, $rating, $review);
        if ($result) {
            $_SESSION['message'] = "Rating saved successfully!";
        } else {
            $_SESSION['error'] = "Failed to save rating";
        }
    }
    
    // Redirect back to the same page
    $redirect_url = 'index.php?page=detail&id=' . $movie_id . '&type=' . $type;
    if (isset($_POST['season'])) {
        $redirect_url .= '&season=' . $_POST['season'];
    }
    if (isset($_POST['episode'])) {
        $redirect_url .= '&episode=' . $_POST['episode'];
    }
    header('Location: ' . $redirect_url);
    exit;
}

// Get user rating functions
function getAverageUserRating($conn, $movie_id) {
    try {
        $stmt = $conn->prepare("SELECT AVG(rating) as avg_rating, COUNT(*) as total_ratings FROM user_ratings WHERE movie_id = ?");
        $stmt->execute([$movie_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error getting average rating: " . $e->getMessage());
        return ['avg_rating' => 0, 'total_ratings' => 0];
    }
}

function getAllUserRatings($conn, $movie_id) {
    try {
        $stmt = $conn->prepare("SELECT * FROM user_ratings WHERE movie_id = ? ORDER BY created_at DESC");
        $stmt->execute([$movie_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error getting all ratings: " . $e->getMessage());
        return [];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MovieFlix - Streaming Film Terbaik</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* ==================== STYLE UMUM ==================== */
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
        
        /* ==================== HEADER ==================== */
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
        
        .nav-content {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .logo {
            font-size: 24px;
            font-weight: bold;
            color: #e50914;
            cursor: pointer;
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
        
        .nav-links a.active {
            color: #e50914;
            font-weight: bold;
        }
        
        .search-container {
            display: flex;
            align-items: center;
        }
        
        .search-container form {
            display: flex;
            align-items: center;
        }
        
        .search-container input {
            padding: 8px 15px;
            border-radius: 20px;
            border: none;
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
            outline: none;
            transition: all 0.3s;
            width: 200px;
        }
        
        .search-container input:focus {
            background-color: rgba(255, 255, 255, 0.2);
            width: 250px;
        }
        
        .search-container button {
            background: none;
            border: none;
            color: white;
            margin-left: -35px;
            cursor: pointer;
        }
        
        /* ==================== USER MENU ==================== */
        .user-menu {
            position: relative;
            margin-left: 15px;
        }
        
        .user-menu-btn {
            display: flex;
            align-items: center;
            gap: 8px;
            color: white;
            text-decoration: none;
            padding: 5px 15px;
            border-radius: 4px;
            background-color: rgba(255, 255, 255, 0.1);
            transition: all 0.3s;
            cursor: pointer;
            border: none;
        }
        
        .user-menu-btn:hover {
            background-color: rgba(255, 255, 255, 0.2);
        }
        
        .user-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background-color: #e50914;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        .user-dropdown {
            position: absolute;
            top: 100%;
            right: 0;
            background-color: #1f1f1f;
            border-radius: 4px;
            min-width: 200px;
            display: none;
            box-shadow: 0 4px 15px rgba(0,0,0,0.5);
            z-index: 1000;
        }
        
        .user-dropdown a {
            display: block;
            padding: 12px 16px;
            color: white;
            text-decoration: none;
            transition: background 0.3s;
        }
        
        .user-dropdown a:hover {
            background-color: #333;
        }
        
        .user-dropdown hr {
            border: none;
            border-top: 1px solid #333;
            margin: 5px 0;
        }
        
        .user-dropdown .logout {
            color: #e50914;
        }
        
        /* ==================== LOGIN PAGE STYLES ==================== */
        .login-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(rgba(0,0,0,0.8), rgba(0,0,0,0.8)), 
                        url('https://image.tmdb.org/t/p/original/wwemzKWzjKYJFfCeiB57q3r4Bcm.png');
            background-size: cover;
            background-position: center;
            padding: 20px;
        }
        
        .login-container {
            background-color: rgba(0,0,0,0.85);
            padding: 40px;
            border-radius: 8px;
            width: 100%;
            max-width: 400px;
            box-shadow: 0 4px 30px rgba(0,0,0,0.5);
            border: 1px solid rgba(255,255,255,0.1);
        }
        
        .login-container .logo {
            text-align: center;
            font-size: 36px;
            margin-bottom: 30px;
        }
        
        .login-container h2 {
            color: white;
            margin-bottom: 25px;
            text-align: center;
            font-size: 28px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            color: #aaa;
            margin-bottom: 5px;
            font-size: 14px;
            font-weight: bold;
        }
        
        .form-group input {
            width: 100%;
            padding: 14px;
            background-color: #333;
            border: 1px solid #444;
            border-radius: 4px;
            color: white;
            font-size: 16px;
            transition: all 0.3s;
        }
        
        .form-group input:focus {
            outline: none;
            border-color: #e50914;
            background-color: #3a3a3a;
        }
        
        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 25px;
        }
        
        .checkbox-group input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: #e50914;
        }
        
        .checkbox-group label {
            color: #ccc;
            cursor: pointer;
        }
        
        .btn-login-submit {
            width: 100%;
            padding: 14px;
            background-color: #e50914;
            color: white;
            border: none;
            border-radius: 4px;
            font-size: 18px;
            font-weight: bold;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn-login-submit:hover {
            background-color: #f40612;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(229, 9, 20, 0.4);
        }
        
        .error-message {
            background-color: rgba(229, 9, 20, 0.15);
            color: #e50914;
            padding: 14px;
            border-radius: 4px;
            margin-bottom: 20px;
            font-size: 14px;
            text-align: center;
            border: 1px solid #e50914;
            font-weight: bold;
        }
        
        .success-message {
            background-color: rgba(75, 181, 67, 0.15);
            color: #4BB543;
            padding: 14px;
            border-radius: 4px;
            margin-bottom: 20px;
            font-size: 14px;
            text-align: center;
            border: 1px solid #4BB543;
            font-weight: bold;
        }
        
        .register-link {
            text-align: center;
            margin-top: 25px;
            color: #aaa;
            font-size: 15px;
        }
        
        .register-link a {
            color: #e50914;
            text-decoration: none;
            font-weight: bold;
            margin-left: 5px;
            transition: color 0.3s;
        }
        
        .register-link a:hover {
            text-decoration: underline;
            color: #f40612;
        }
        
        /* ==================== HERO SECTION ==================== */
        .hero {
            height: 100vh;
            background-size: cover;
            background-position: center;
            display: flex;
            align-items: center;
            position: relative;
        }
        
        .hero::after {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: linear-gradient(to top, #141414 0%, transparent 100%);
        }
        
        .hero-content {
            position: relative;
            z-index: 1;
            max-width: 600px;
        }
        
        .hero-title {
            font-size: 3rem;
            margin-bottom: 20px;
        }
        
        .hero-description {
            margin-bottom: 30px;
            line-height: 1.6;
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
        
        .movie-section {
            padding: 60px 0;
        }
        
        .section-title {
            font-size: 24px;
            margin-bottom: 20px;
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .type-tabs {
            display: flex;
            gap: 10px;
        }
        
        .type-tab {
            padding: 8px 20px;
            background-color: rgba(255, 255, 255, 0.1);
            border-radius: 20px;
            color: white;
            text-decoration: none;
            transition: all 0.3s;
        }
        
        .type-tab:hover {
            background-color: rgba(255, 255, 255, 0.2);
        }
        
        .type-tab.active {
            background-color: #e50914;
        }
        
        .movie-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 20px;
        }
        
        .movie-card {
            transition: transform 0.3s;
        }
        
        .movie-card:hover {
            transform: translateY(-10px);
        }
        
        .movie-poster {
            width: 100%;
            height: 300px;
            border-radius: 8px;
            object-fit: cover;
        }
        
        .movie-info {
            margin-top: 10px;
        }
        
        .movie-title {
            font-size: 16px;
            margin-bottom: 5px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .movie-meta {
            display: flex;
            justify-content: space-between;
            font-size: 14px;
            color: #aaa;
        }
        
        .my-list-btn {
            background: none;
            border: none;
            color: white;
            cursor: pointer;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 5px;
            margin-top: 10px;
            text-decoration: none;
            padding: 5px 0;
        }
        
        .my-list-btn i {
            color: #e50914;
        }
        
        /* ==================== MOVIE DETAIL ==================== */
        .movie-detail {
            padding-top: 100px;
            display: flex;
            gap: 30px;
        }
        
        .detail-poster {
            flex: 0 0 300px;
        }
        
        .detail-poster img {
            width: 100%;
            border-radius: 8px;
        }
        
        .detail-content {
            flex: 1;
        }
        
        .detail-title {
            font-size: 36px;
            margin-bottom: 10px;
        }
        
        .detail-meta {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
            color: #aaa;
            flex-wrap: wrap;
        }
        
        .detail-overview {
            margin-bottom: 30px;
            line-height: 1.6;
        }
        
        /* ==================== STREAMING SECTION ==================== */
        .streaming-section {
            margin-top: 30px;
            padding: 20px;
            background-color: rgba(255, 255, 255, 0.05);
            border-radius: 8px;
        }
        
        .streaming-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .streaming-header h3 {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .streaming-header h3 i {
            color: #e50914;
        }
        
        .streaming-links {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 15px;
        }
        
        .stream-link {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 15px;
            background-color: rgba(255, 255, 255, 0.1);
            border-radius: 8px;
            cursor: pointer;
            border: 1px solid transparent;
            transition: all 0.3s;
        }
        
        .stream-link:hover {
            background-color: rgba(229, 9, 20, 0.3);
            transform: translateY(-2px);
            border-color: #e50914;
        }
        
        .stream-quality {
            padding: 5px 10px;
            background-color: #e50914;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
        }
        
        .stream-server {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .stream-server i {
            color: #e50914;
        }
        
        /* ==================== TRAILER ==================== */
        .trailer-container {
            margin-top: 40px;
        }
        
        .trailer-iframe {
            width: 100%;
            height: 500px;
            border: none;
            border-radius: 8px;
        }
        
        /* ==================== SEASON SELECTOR ==================== */
        .season-selector {
            margin: 20px 0;
            padding: 20px;
            background-color: rgba(255, 255, 255, 0.03);
            border-radius: 8px;
        }
        
        .season-selector select {
            padding: 10px 20px;
            background-color: rgba(255, 255, 255, 0.1);
            border: 1px solid #444;
            border-radius: 4px;
            color: white;
            cursor: pointer;
            font-size: 16px;
            margin-bottom: 15px;
        }
        
        .season-selector select:focus {
            outline: none;
            border-color: #e50914;
        }
        
        .episode-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(50px, 1fr));
            gap: 10px;
            margin-top: 15px;
        }
        
        .episode-btn {
            padding: 10px;
            background-color: rgba(255, 255, 255, 0.1);
            border: 1px solid #444;
            border-radius: 4px;
            color: white;
            text-decoration: none;
            text-align: center;
            transition: all 0.3s;
            display: block;
        }
        
        .episode-btn:hover {
            background-color: #e50914;
            border-color: #e50914;
        }
        
        .episode-btn.active {
            background-color: #e50914;
            border-color: #e50914;
        }
        
        /* ==================== RATING SECTION ==================== */
        .rating-section {
            margin-top: 40px;
            padding: 20px;
            background-color: rgba(255, 255, 255, 0.05);
            border-radius: 8px;
        }
        
        .rating-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .average-rating {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .average-stars {
            color: #ffc107;
            font-size: 20px;
        }
        
        .rating-count {
            color: #aaa;
            font-size: 14px;
        }
        
        .rating-form {
            margin-bottom: 30px;
        }
        
        .star-rating {
            display: flex;
            flex-direction: row-reverse;
            justify-content: flex-end;
            gap: 5px;
            margin-bottom: 15px;
        }
        
        .star-rating input {
            display: none;
        }
        
        .star-rating label {
            font-size: 30px;
            color: #444;
            cursor: pointer;
            transition: color 0.2s;
        }
        
        .star-rating label:hover,
        .star-rating label:hover ~ label,
        .star-rating input:checked ~ label {
            color: #ffc107;
        }
        
        .review-textarea {
            width: 100%;
            padding: 10px;
            background-color: rgba(255, 255, 255, 0.1);
            border: 1px solid #444;
            border-radius: 4px;
            color: white;
            resize: vertical;
            margin-bottom: 15px;
        }
        
        .review-textarea:focus {
            outline: none;
            border-color: #e50914;
        }
        
        .rating-item {
            padding: 15px;
            border-bottom: 1px solid #333;
        }
        
        .rating-item:last-child {
            border-bottom: none;
        }
        
        .rating-user {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        
        .rating-user-stars {
            color: #ffc107;
        }
        
        .rating-date {
            color: #aaa;
            font-size: 12px;
        }
        
        .rating-review {
            color: #ddd;
            line-height: 1.6;
        }
        
        .no-ratings {
            text-align: center;
            color: #aaa;
            padding: 20px;
        }
        
        /* ==================== HISTORY GRID ==================== */
        .history-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 15px;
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
            border-radius: 4px;
            object-fit: cover;
        }
        
        .history-info {
            margin-top: 8px;
        }
        
        .history-title {
            font-size: 14px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .history-date {
            font-size: 12px;
            color: #aaa;
        }
        
        /* ==================== MODAL ==================== */
        #playModal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.95);
            z-index: 1000;
        }
        
        #playModal > div {
            position: relative;
            width: 100%;
            height: 100%;
        }
        
        #playModal button {
            position: absolute;
            top: 20px;
            right: 20px;
            background: #e50914;
            border: none;
            color: white;
            font-size: 30px;
            width: 50px;
            height: 50px;
            border-radius: 50%;
            cursor: pointer;
            z-index: 1001;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        }
        
        #playModal button:hover {
            transform: scale(1.1);
            background: #f40612;
        }
        
        #modalServerSelect {
            position: absolute;
            top: 20px;
            left: 20px;
            z-index: 1001;
            padding: 10px 20px;
            background-color: #333;
            color: white;
            border: 1px solid #444;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
        }
        
        #modalServerSelect:focus {
            outline: none;
            border-color: #e50914;
        }
        
        #playerFrame {
            width: 100%;
            height: 100%;
            border: none;
            background: black;
        }
        
        /* ==================== CATEGORY TABS ==================== */
        .category-tabs {
            margin-bottom: 30px;
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        /* ==================== PAGINATION ==================== */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin-top: 40px;
        }
        
        /* ==================== RESPONSIVE ==================== */
        @media (max-width: 768px) {
            .movie-detail {
                flex-direction: column;
                padding-top: 80px;
            }
            
            .detail-poster {
                flex: 1;
                margin-bottom: 20px;
            }
            
            .hero-title {
                font-size: 2rem;
            }
            
            .detail-title {
                font-size: 28px;
            }
            
            .trailer-iframe {
                height: 300px;
            }
            
            .nav-content {
                flex-direction: column;
                align-items: flex-start;
                width: 100%;
            }
            
            .nav-links {
                width: 100%;
                justify-content: space-between;
                flex-wrap: wrap;
            }
            
            .search-container {
                width: 100%;
            }
            
            .search-container input {
                width: 100%;
            }
            
            .search-container input:focus {
                width: 100%;
            }
            
            .section-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .rating-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .streaming-links {
                grid-template-columns: 1fr;
            }
            
            #playModal button {
                top: 10px;
                right: 10px;
                width: 40px;
                height: 40px;
                font-size: 24px;
            }
            
            #modalServerSelect {
                top: 10px;
                left: 10px;
                padding: 8px 15px;
                font-size: 12px;
            }
        }
    </style>
</head>
<body>
    <?php if ($show_login): ?>
        <!-- ==================== HALAMAN LOGIN ==================== -->
        <div class="login-page">
            <div class="login-container">
                <div class="logo">MOVIEFLIX</div>
                <h2>Sign In</h2>
                
                <?php if (!empty($login_error)): ?>
                    <div class="error-message">
                        <i class="fas fa-exclamation-circle"></i> 
                        <?= htmlspecialchars($login_error) ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <input type="hidden" name="login_submit" value="1">
                    
                    <div class="form-group">
                        <label for="username">
                            <i class="fas fa-user"></i> Username or Email
                        </label>
                        <input type="text" id="username" name="username" 
                               value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" 
                               placeholder="Enter your username or email"
                               required autofocus>
                    </div>
                    
                    <div class="form-group">
                        <label for="password">
                            <i class="fas fa-lock"></i> Password
                        </label>
                        <input type="password" id="password" name="password" 
                               placeholder="Enter your password"
                               required>
                    </div>
                    
                    <div class="checkbox-group">
                        <input type="checkbox" id="remember" name="remember">
                        <label for="remember">Remember me for 30 days</label>
                    </div>
                    
                    <button type="submit" class="btn-login-submit">
                        <i class="fas fa-sign-in-alt"></i> Sign In
                    </button>
                </form>
                
                <div class="register-link">
                    New to MovieFlix? <a href="register.php">Create an account</a>
                </div>
            </div>
        </div>
    <?php else: ?>
        <!-- ==================== HALAMAN UTAMA (SETELAH LOGIN) ==================== -->
        <header>
            <div class="container">
                <div class="navbar">
                    <div class="logo" onclick="window.location.href='index.php'">MOVIEFLIX</div>
                    <div class="nav-content">
                        <div class="nav-links">
                            <a href="index.php?page=home" class="<?= $page === 'home' ? 'active' : '' ?>">Home</a>
                            <a href="index.php?page=movies&type=movie" class="<?= $page === 'movies' ? 'active' : '' ?>">Movies</a>
                            <a href="index.php?page=tvshows&type=tv" class="<?= $page === 'tvshows' ? 'active' : '' ?>">TV Shows</a>
                            <a href="index.php?page=my_list" class="<?= $page === 'my_list' ? 'active' : '' ?>">My List</a>
                            <a href="index.php?page=history" class="<?= $page === 'history' ? 'active' : '' ?>">History</a>
                        </div>
                        
                        <div class="search-container">
                            <form action="index.php" method="GET">
                                <input type="hidden" name="page" value="search">
                                <input type="text" name="query" placeholder="Search movies..." value="<?= isset($_GET['query']) ? htmlspecialchars($_GET['query']) : '' ?>">
                                <button type="submit"><i class="fas fa-search"></i></button>
                            </form>
                        </div>
                        
                        <!-- User Menu -->
                        <div class="user-menu">
                            <div class="user-menu-btn" onclick="toggleUserMenu()">
                                <div class="user-avatar">
                                    <?= strtoupper(substr($_SESSION['username'] ?? 'U', 0, 1)) ?>
                                </div>
                                <span><?= htmlspecialchars($_SESSION['username'] ?? 'User') ?></span>
                                <i class="fas fa-chevron-down"></i>
                            </div>
                            <div class="user-dropdown" id="userDropdown">
                                <a href="profile.php"><i class="fas fa-user"></i> Profile</a>
                                <a href="index.php?page=my_list"><i class="fas fa-list"></i> My List</a>
                                <a href="index.php?page=history"><i class="fas fa-history"></i> History</a>
                                <hr>
                                <a href="logout.php" class="logout" onclick="return confirm('Are you sure you want to logout?')">
                                    <i class="fas fa-sign-out-alt"></i> Logout
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="container error-message" style="margin-top: 80px;">
                <i class="fas fa-exclamation-circle"></i> 
                <?= $_SESSION['error'] ?>
                <?php unset($_SESSION['error']); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['message'])): ?>
            <div class="container success-message" style="margin-top: 80px;">
                <i class="fas fa-check-circle"></i> 
                <?= $_SESSION['message'] ?>
                <?php unset($_SESSION['message']); ?>
            </div>
        <?php endif; ?>

        <?php if ($page === 'home'): ?>
            <?php
            $trending = getTMDBData('/trending/movie/week');
            if (!isset($trending['error']) && !empty($trending['results'])) {
                $featured = $trending['results'][array_rand($trending['results'])];
            } else {
                $featured = ['title' => 'Welcome to MovieFlix', 'overview' => 'Discover the best movies and TV shows', 'id' => 0, 'backdrop_path' => ''];
            }
            ?>
            
            <section class="hero" style="background-image: url('<?= getBackdropUrl($featured['backdrop_path'] ?? '') ?>')">
                <div class="container">
                    <div class="hero-content">
                        <h1 class="hero-title"><?= htmlspecialchars($featured['title'] ?? 'Welcome to MovieFlix') ?></h1>
                        <p class="hero-description"><?= htmlspecialchars(substr($featured['overview'] ?? 'Discover the best movies and TV shows', 0, 200)) ?>...</p>
                        <div style="display: flex; gap: 15px;">
                            <?php if (isset($featured['id']) && $featured['id'] > 0): ?>
                                <button class="btn btn-primary play-button" data-id="<?= $featured['id'] ?>" data-type="movie">
                                    <i class="fas fa-play"></i> Play Now
                                </button>
                                <a href="index.php?page=detail&id=<?= $featured['id'] ?>&type=movie" class="btn btn-secondary">
                                    <i class="fas fa-info-circle"></i> More Info
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </section>

            <main class="container">
                <?php if (!empty($userHistory)): ?>
                <section class="movie-section">
                    <div class="section-header">
                        <h2 class="section-title">Continue Watching</h2>
                        <a href="index.php?page=history" class="btn btn-secondary">View All</a>
                    </div>
                    <div class="history-grid">
                        <?php foreach ($userHistory as $history): ?>
                            <div class="history-item">
                                <a href="index.php?page=detail&id=<?= $history['movie_id'] ?>&type=movie">
                                    <img src="<?= getPosterUrl($history['poster_path'] ?? '') ?>" alt="<?= htmlspecialchars($history['movie_title'] ?? '') ?>" class="history-poster">
                                </a>
                                <div class="history-info">
                                    <h4 class="history-title"><?= htmlspecialchars($history['movie_title'] ?? '') ?></h4>
                                    <span class="history-date"><?= date('M d, H:i', strtotime($history['watched_at'] ?? 'now')) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>

                <section class="movie-section">
                    <div class="section-header">
                        <h2 class="section-title">Trending Movies</h2>
                        <a href="index.php?page=movies&type=movie" class="btn btn-secondary">View All</a>
                    </div>
                    <div class="movie-grid">
                        <?php 
                        if (!isset($trending['error']) && !empty($trending['results'])) {
                            foreach (array_slice($trending['results'], 0, 10) as $movie): 
                        ?>
                            <div class="movie-card">
                                <a href="index.php?page=detail&id=<?= $movie['id'] ?>&type=movie">
                                    <img src="<?= getPosterUrl($movie['poster_path'] ?? '') ?>" alt="<?= htmlspecialchars($movie['title'] ?? '') ?>" class="movie-poster">
                                </a>
                                <div class="movie-info">
                                    <h3 class="movie-title"><?= htmlspecialchars($movie['title'] ?? '') ?></h3>
                                    <div class="movie-meta">
                                        <span><?= isset($movie['release_date']) ? substr($movie['release_date'], 0, 4) : 'N/A' ?></span>
                                        <span>⭐ <?= isset($movie['vote_average']) ? round($movie['vote_average'], 1) : 'N/A' ?></span>
                                    </div>
                                    <?php if (in_array($movie['id'], $myList)): ?>
                                        <a href="index.php?remove_from_list=<?= $movie['id'] ?>&page=home" class="my-list-btn">
                                            <i class="fas fa-check"></i> Remove from List
                                        </a>
                                    <?php else: ?>
                                        <a href="index.php?add_to_list=1&movie_id=<?= $movie['id'] ?>&page=home" class="my-list-btn">
                                            <i class="fas fa-plus"></i> Add to List
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php 
                            endforeach;
                        } 
                        ?>
                    </div>
                </section>

                <section class="movie-section">
                    <div class="section-header">
                        <h2 class="section-title">Trending TV Shows</h2>
                        <a href="index.php?page=tvshows&type=tv" class="btn btn-secondary">View All</a>
                    </div>
                    <div class="movie-grid">
                        <?php
                        $trending_tv = getTMDBData('/trending/tv/week');
                        if (!isset($trending_tv['error']) && !empty($trending_tv['results'])) {
                            foreach (array_slice($trending_tv['results'], 0, 10) as $show): 
                        ?>
                            <div class="movie-card">
                                <a href="index.php?page=detail&id=<?= $show['id'] ?>&type=tv">
                                    <img src="<?= getPosterUrl($show['poster_path'] ?? '') ?>" alt="<?= htmlspecialchars($show['name'] ?? '') ?>" class="movie-poster">
                                </a>
                                <div class="movie-info">
                                    <h3 class="movie-title"><?= htmlspecialchars($show['name'] ?? '') ?></h3>
                                    <div class="movie-meta">
                                        <span><?= isset($show['first_air_date']) ? substr($show['first_air_date'], 0, 4) : 'N/A' ?></span>
                                        <span>⭐ <?= isset($show['vote_average']) ? round($show['vote_average'], 1) : 'N/A' ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php 
                            endforeach;
                        } 
                        ?>
                    </div>
                </section>
            </main>

        <?php elseif ($page === 'movies'): ?>
            <main class="container" style="padding-top: 100px;">
                <div class="section-header">
                    <h1 class="section-title">Movies</h1>
                    <div class="type-tabs">
                        <a href="index.php?page=movies&type=movie" class="type-tab <?= $media_type === 'movie' ? 'active' : '' ?>">Movies</a>
                        <a href="index.php?page=tvshows&type=tv" class="type-tab">TV Shows</a>
                    </div>
                </div>
                
                <?php
                $category = isset($_GET['category']) ? $_GET['category'] : 'popular';
                $page_num = isset($_GET['page_num']) ? (int)$_GET['page_num'] : 1;
                
                switch($category) {
                    case 'now_playing':
                        $movies = getTMDBData('/movie/now_playing', ['page' => $page_num]);
                        $title = 'Now Playing';
                        break;
                    case 'top_rated':
                        $movies = getTMDBData('/movie/top_rated', ['page' => $page_num]);
                        $title = 'Top Rated';
                        break;
                    case 'upcoming':
                        $movies = getTMDBData('/movie/upcoming', ['page' => $page_num]);
                        $title = 'Upcoming';
                        break;
                    default:
                        $movies = getTMDBData('/movie/popular', ['page' => $page_num]);
                        $title = 'Popular';
                }
                ?>
                
                <div class="category-tabs">
                    <a href="index.php?page=movies&type=movie&category=popular" class="btn btn-secondary <?= $category === 'popular' ? 'btn-primary' : '' ?>">Popular</a>
                    <a href="index.php?page=movies&type=movie&category=now_playing" class="btn btn-secondary <?= $category === 'now_playing' ? 'btn-primary' : '' ?>">Now Playing</a>
                    <a href="index.php?page=movies&type=movie&category=top_rated" class="btn btn-secondary <?= $category === 'top_rated' ? 'btn-primary' : '' ?>">Top Rated</a>
                    <a href="index.php?page=movies&type=movie&category=upcoming" class="btn btn-secondary <?= $category === 'upcoming' ? 'btn-primary' : '' ?>">Upcoming</a>
                </div>
                
                <h2 class="section-title"><?= $title ?> Movies</h2>
                
                <?php if (isset($movies['error'])): ?>
                    <div class="error-message">Failed to load movies. Please try again later.</div>
                <?php elseif (empty($movies['results'])): ?>
                    <div class="no-ratings">No movies found.</div>
                <?php else: ?>
                    <div class="movie-grid">
                        <?php foreach ($movies['results'] as $movie): ?>
                            <div class="movie-card">
                                <a href="index.php?page=detail&id=<?= $movie['id'] ?>&type=movie">
                                    <img src="<?= getPosterUrl($movie['poster_path'] ?? '') ?>" alt="<?= htmlspecialchars($movie['title'] ?? '') ?>" class="movie-poster">
                                </a>
                                <div class="movie-info">
                                    <h3 class="movie-title"><?= htmlspecialchars($movie['title'] ?? '') ?></h3>
                                    <div class="movie-meta">
                                        <span><?= isset($movie['release_date']) ? substr($movie['release_date'], 0, 4) : 'N/A' ?></span>
                                        <span>⭐ <?= isset($movie['vote_average']) ? round($movie['vote_average'], 1) : 'N/A' ?></span>
                                    </div>
                                    <?php if (in_array($movie['id'], $myList)): ?>
                                        <a href="index.php?remove_from_list=<?= $movie['id'] ?>&page=movies&type=movie&category=<?= $category ?>" class="my-list-btn">
                                            <i class="fas fa-check"></i> Remove from List
                                        </a>
                                    <?php else: ?>
                                        <a href="index.php?add_to_list=1&movie_id=<?= $movie['id'] ?>&page=movies&type=movie&category=<?= $category ?>" class="my-list-btn">
                                            <i class="fas fa-plus"></i> Add to List
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if (isset($movies['total_pages']) && $movies['total_pages'] > 1): ?>
                    <div class="pagination">
                        <?php if ($page_num > 1): ?>
                            <a href="index.php?page=movies&type=movie&category=<?= $category ?>&page_num=<?= $page_num - 1 ?>" class="btn btn-secondary">
                                <i class="fas fa-chevron-left"></i> Previous
                            </a>
                        <?php endif; ?>
                        
                        <span style="padding: 10px; background-color: rgba(255,255,255,0.1); border-radius: 4px;">
                            Page <?= $page_num ?> of <?= $movies['total_pages'] ?>
                        </span>
                        
                        <?php if ($page_num < $movies['total_pages']): ?>
                            <a href="index.php?page=movies&type=movie&category=<?= $category ?>&page_num=<?= $page_num + 1 ?>" class="btn btn-secondary">
                                Next <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
            </main>
            
        <?php elseif ($page === 'tvshows'): ?>
            <main class="container" style="padding-top: 100px;">
                <div class="section-header">
                    <h1 class="section-title">TV Shows</h1>
                    <div class="type-tabs">
                        <a href="index.php?page=movies&type=movie" class="type-tab">Movies</a>
                        <a href="index.php?page=tvshows&type=tv" class="type-tab <?= $media_type === 'tv' ? 'active' : '' ?>">TV Shows</a>
                    </div>
                </div>
                
                <?php
                $category = isset($_GET['category']) ? $_GET['category'] : 'popular';
                $page_num = isset($_GET['page_num']) ? (int)$_GET['page_num'] : 1;
                
                switch($category) {
                    case 'airing_today':
                        $shows = getTMDBData('/tv/airing_today', ['page' => $page_num]);
                        $title = 'Airing Today';
                        break;
                    case 'on_the_air':
                        $shows = getTMDBData('/tv/on_the_air', ['page' => $page_num]);
                        $title = 'On The Air';
                        break;
                    case 'top_rated':
                        $shows = getTMDBData('/tv/top_rated', ['page' => $page_num]);
                        $title = 'Top Rated';
                        break;
                    default:
                        $shows = getTMDBData('/tv/popular', ['page' => $page_num]);
                        $title = 'Popular';
                }
                ?>
                
                <div class="category-tabs">
                    <a href="index.php?page=tvshows&type=tv&category=popular" class="btn btn-secondary <?= $category === 'popular' ? 'btn-primary' : '' ?>">Popular</a>
                    <a href="index.php?page=tvshows&type=tv&category=airing_today" class="btn btn-secondary <?= $category === 'airing_today' ? 'btn-primary' : '' ?>">Airing Today</a>
                    <a href="index.php?page=tvshows&type=tv&category=on_the_air" class="btn btn-secondary <?= $category === 'on_the_air' ? 'btn-primary' : '' ?>">On The Air</a>
                    <a href="index.php?page=tvshows&type=tv&category=top_rated" class="btn btn-secondary <?= $category === 'top_rated' ? 'btn-primary' : '' ?>">Top Rated</a>
                </div>
                
                <h2 class="section-title"><?= $title ?> TV Shows</h2>
                
                <?php if (isset($shows['error'])): ?>
                    <div class="error-message">Failed to load TV shows. Please try again later.</div>
                <?php elseif (empty($shows['results'])): ?>
                    <div class="no-ratings">No TV shows found.</div>
                <?php else: ?>
                    <div class="movie-grid">
                        <?php foreach ($shows['results'] as $show): ?>
                            <div class="movie-card">
                                <a href="index.php?page=detail&id=<?= $show['id'] ?>&type=tv">
                                    <img src="<?= getPosterUrl($show['poster_path'] ?? '') ?>" alt="<?= htmlspecialchars($show['name'] ?? '') ?>" class="movie-poster">
                                </a>
                                <div class="movie-info">
                                    <h3 class="movie-title"><?= htmlspecialchars($show['name'] ?? '') ?></h3>
                                    <div class="movie-meta">
                                        <span><?= isset($show['first_air_date']) ? substr($show['first_air_date'], 0, 4) : 'N/A' ?></span>
                                        <span>⭐ <?= isset($show['vote_average']) ? round($show['vote_average'], 1) : 'N/A' ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if (isset($shows['total_pages']) && $shows['total_pages'] > 1): ?>
                    <div class="pagination">
                        <?php if ($page_num > 1): ?>
                            <a href="index.php?page=tvshows&type=tv&category=<?= $category ?>&page_num=<?= $page_num - 1 ?>" class="btn btn-secondary">
                                <i class="fas fa-chevron-left"></i> Previous
                            </a>
                        <?php endif; ?>
                        
                        <span style="padding: 10px; background-color: rgba(255,255,255,0.1); border-radius: 4px;">
                            Page <?= $page_num ?> of <?= $shows['total_pages'] ?>
                        </span>
                        
                        <?php if ($page_num < $shows['total_pages']): ?>
                            <a href="index.php?page=tvshows&type=tv&category=<?= $category ?>&page_num=<?= $page_num + 1 ?>" class="btn btn-secondary">
                                Next <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                <?php endif; ?>
            </main>

        <?php elseif ($page === 'my_list'): ?>
            <main class="container" style="padding-top: 100px;">
                <h1 class="section-title">My List</h1>
                
                <?php if (empty($myList)): ?>
                    <div style="text-align: center; padding: 50px 0;">
                        <p style="font-size: 18px; color: #aaa; margin-bottom: 20px;">Your list is empty. Add movies to watch later!</p>
                        <a href="index.php?page=movies" class="btn btn-primary">Browse Movies</a>
                    </div>
                <?php else: ?>
                    <div class="movie-grid">
                        <?php foreach ($myList as $movie_id): 
                            $movie = getTMDBData("/movie/$movie_id");
                            if ($movie && !isset($movie['error'])): 
                        ?>
                            <div class="movie-card">
                                <a href="index.php?page=detail&id=<?= $movie['id'] ?>&type=movie">
                                    <img src="<?= getPosterUrl($movie['poster_path'] ?? '') ?>" alt="<?= htmlspecialchars($movie['title'] ?? '') ?>" class="movie-poster">
                                </a>
                                <div class="movie-info">
                                    <h3 class="movie-title"><?= htmlspecialchars($movie['title'] ?? '') ?></h3>
                                    <div class="movie-meta">
                                        <span><?= isset($movie['release_date']) ? substr($movie['release_date'], 0, 4) : 'N/A' ?></span>
                                        <span>⭐ <?= isset($movie['vote_average']) ? round($movie['vote_average'], 1) : 'N/A' ?></span>
                                    </div>
                                    <a href="index.php?remove_from_list=<?= $movie['id'] ?>&page=my_list" class="my-list-btn">
                                        <i class="fas fa-trash"></i> Remove
                                    </a>
                                </div>
                            </div>
                        <?php endif; endforeach; ?>
                    </div>
                <?php endif; ?>
            </main>

        <?php elseif ($page === 'history'): ?>
            <main class="container" style="padding-top: 100px;">
                <h1 class="section-title">Watch History</h1>
                
                <?php if (empty($userHistory)): ?>
                    <div style="text-align: center; padding: 50px 0;">
                        <p style="font-size: 18px; color: #aaa; margin-bottom: 20px;">No watch history yet. Start watching movies!</p>
                        <a href="index.php?page=movies" class="btn btn-primary">Browse Movies</a>
                    </div>
                <?php else: ?>
                    <div class="history-grid" style="grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));">
                        <?php foreach ($userHistory as $history): ?>
                            <div class="history-item">
                                <a href="index.php?page=detail&id=<?= $history['movie_id'] ?>&type=movie">
                                    <img src="<?= getPosterUrl($history['poster_path'] ?? '') ?>" alt="<?= htmlspecialchars($history['movie_title'] ?? '') ?>" class="history-poster">
                                </a>
                                <div class="history-info">
                                    <h4 class="history-title"><?= htmlspecialchars($history['movie_title'] ?? '') ?></h4>
                                    <span class="history-date">Watched: <?= date('M d, Y H:i', strtotime($history['watched_at'] ?? 'now')) ?></span>
                                    <a href="index.php?page=detail&id=<?= $history['movie_id'] ?>&type=movie" class="my-list-btn" style="margin-top: 5px;">
                                        <i class="fas fa-play"></i> Watch Again
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </main>

        <?php elseif ($page === 'detail' && $movie_id): ?>
            <?php
            $type = isset($_GET['type']) ? $_GET['type'] : 'movie';
            
            if ($type === 'movie') {
                $item = getTMDBData("/movie/$movie_id", ['append_to_response' => 'videos,credits,recommendations']);
                $title_field = 'title';
                $date_field = 'release_date';
                $title = $item['title'] ?? '';
                
                // Get streaming links
                $streaming_links = getStreamingLinks($movie_id, 'movie');
                
                // Save to history
                if (!isset($item['error'])) {
                    saveToHistory($conn, $_SESSION['user_id'], $movie_id, $title, $item['poster_path'] ?? '');
                }
            } else {
                $item = getTMDBData("/tv/$movie_id", ['append_to_response' => 'videos,credits,recommendations']);
                $title_field = 'name';
                $date_field = 'first_air_date';
                $title = $item['name'] ?? '';
                
                // Get streaming links
                $streaming_links = getStreamingLinks($movie_id, 'tv', $season, $episode);
                
                // Get seasons and episodes
                $seasons = $item['seasons'] ?? [];
                $total_episodes = 0;
                if (!empty($seasons)) {
                    foreach ($seasons as $s) {
                        if (isset($s['season_number']) && $s['season_number'] == $season) {
                            $total_episodes = $s['episode_count'] ?? 0;
                            break;
                        }
                    }
                }
            }
            
            $trailer_key = null;
            if (isset($item['videos']['results']) && is_array($item['videos']['results'])) {
                foreach ($item['videos']['results'] as $video) {
                    if (isset($video['type']) && $video['type'] === 'Trailer' && isset($video['site']) && $video['site'] === 'YouTube') {
                        $trailer_key = $video['key'];
                        break;
                    }
                }
            }
            
            // Get user rating
            $userRating = getUserRating($conn, $_SESSION['user_id'], $movie_id);
            $avgRating = getAverageUserRating($conn, $movie_id);
            $allRatings = getAllUserRatings($conn, $movie_id);
            ?>
            
            <?php if (isset($item['error'])): ?>
                <main class="container" style="padding-top: 100px;">
                    <div class="error-message">Failed to load movie details. Please try again later.</div>
                </main>
            <?php else: ?>
            
            <main class="container">
                <div class="movie-detail">
                    <div class="detail-poster">
                        <img src="<?= getPosterUrl($item['poster_path'] ?? '', 'original') ?>" alt="<?= htmlspecialchars($title) ?>">
                    </div>
                    
                    <div class="detail-content">
                        <h1 class="detail-title"><?= htmlspecialchars($title) ?> 
                            <span>(<?= isset($item[$date_field]) ? substr($item[$date_field], 0, 4) : 'N/A' ?>)</span>
                        </h1>
                        
                        <div class="detail-meta">
                            <?php if ($type === 'movie' && isset($item['runtime'])): ?>
                                <span><i class="far fa-clock"></i> <?= $item['runtime'] ?> min</span>
                            <?php elseif ($type === 'tv'): ?>
                                <span><i class="fas fa-tv"></i> <?= $item['number_of_seasons'] ?? 'N/A' ?> Seasons</span>
                            <?php endif; ?>
                            <span><i class="fas fa-star" style="color: #ffc107;"></i> <?= isset($item['vote_average']) ? round($item['vote_average'], 1) : 'N/A' ?></span>
                            <span><i class="fas fa-film"></i> <?= isset($item['genres']) ? implode(', ', array_column($item['genres'], 'name')) : 'N/A' ?></span>
                        </div>
                        
                        <div class="detail-overview">
                            <h3>Overview</h3>
                            <p><?= htmlspecialchars($item['overview'] ?? 'No overview available.') ?></p>
                        </div>
                        
                        <!-- Cast Section -->
                        <?php if (isset($item['credits']['cast']) && !empty($item['credits']['cast'])): ?>
                        <div style="margin-top: 20px;">
                            <h3>Cast</h3>
                            <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-top: 10px;">
                                <?php foreach (array_slice($item['credits']['cast'], 0, 5) as $cast): ?>
                                    <span style="background-color: rgba(255,255,255,0.1); padding: 5px 15px; border-radius: 20px; font-size: 14px;">
                                        <?= htmlspecialchars($cast['name'] ?? '') ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <div style="display: flex; gap: 15px; margin-top: 30px; flex-wrap: wrap;">
                            <?php if ($type === 'movie'): ?>
                                <button class="btn btn-primary play-button" data-id="<?= $movie_id ?>" data-type="movie" data-server="vidsrc">
                                    <i class="fas fa-play"></i> Play Now
                                </button>
                            <?php else: ?>
                                <button class="btn btn-primary play-button" data-id="<?= $movie_id ?>" data-type="tv" data-season="<?= $season ?>" data-episode="<?= $episode ?>" data-server="vidsrc">
                                    <i class="fas fa-play"></i> Play S<?= $season ?>E<?= $episode ?>
                                </button>
                            <?php endif; ?>
                            
                            <?php if (in_array($movie_id, $myList)): ?>
                                <a href="index.php?remove_from_list=<?= $movie_id ?>&page=detail&id=<?= $movie_id ?>&type=<?= $type ?>" class="btn btn-secondary">
                                    <i class="fas fa-check"></i> Remove from List
                                </a>
                            <?php else: ?>
                                <a href="index.php?add_to_list=1&movie_id=<?= $movie_id ?>&page=detail&id=<?= $movie_id ?>&type=<?= $type ?>" class="btn btn-secondary">
                                    <i class="fas fa-plus"></i> Add to List
                                </a>
                            <?php endif; ?>
                        </div>
                        
                        <!-- TV Show Season/Episode Selector -->
                        <?php if ($type === 'tv' && !empty($seasons)): ?>
                        <div class="season-selector">
                            <select id="seasonSelect" onchange="changeSeason(this.value)">
                                <?php foreach ($seasons as $s): ?>
                                    <?php if (isset($s['season_number']) && $s['season_number'] > 0): ?>
                                        <option value="<?= $s['season_number'] ?>" <?= $s['season_number'] == $season ? 'selected' : '' ?>>
                                            Season <?= $s['season_number'] ?> (<?= $s['episode_count'] ?? 0 ?> episodes)
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </select>
                            
                            <?php if ($total_episodes > 0): ?>
                            <div class="episode-grid">
                                <?php for ($i = 1; $i <= min($total_episodes, 30); $i++): ?>
                                    <a href="index.php?page=detail&id=<?= $movie_id ?>&type=tv&season=<?= $season ?>&episode=<?= $i ?>" 
                                       class="episode-btn <?= $i == $episode ? 'active' : '' ?>">
                                        <?= $i ?>
                                    </a>
                                <?php endfor; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Streaming Links Section -->
                        <?php if (!empty($streaming_links)): ?>
                        <div class="streaming-section">
                            <div class="streaming-header">
                                <h3><i class="fas fa-server"></i> Streaming Servers</h3>
                                <span class="stream-source">Multiple Sources Available</span>
                            </div>
                            
                            <div class="streaming-links">
                                <?php foreach ($streaming_links as $key => $link): ?>
                                    <div class="stream-link" onclick="playOnServer('<?= $movie_id ?>', '<?= $type ?>', '<?= $key ?>', <?= $season ?>, <?= $episode ?>)">
                                        <div class="stream-server">
                                            <i class="fas fa-play-circle"></i>
                                            <span><?= htmlspecialchars($link['name']) ?></span>
                                        </div>
                                        <span class="stream-quality"><?= htmlspecialchars($link['quality']) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <?php if ($trailer_key): ?>
                        <div class="trailer-container">
                            <h3><i class="fab fa-youtube" style="color: #ff0000;"></i> Trailer</h3>
                            <iframe class="trailer-iframe" 
                                    src="https://www.youtube.com/embed/<?= $trailer_key ?>?autoplay=0&rel=0" 
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" 
                                    allowfullscreen></iframe>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Recommendations -->
                        <?php if (!empty($item['recommendations']['results'])): ?>
                        <div style="margin-top: 40px;">
                            <h3><i class="fas fa-thumbs-up"></i> You May Also Like</h3>
                            <div class="movie-grid" style="margin-top: 20px;">
                                <?php foreach (array_slice($item['recommendations']['results'], 0, 6) as $rec): ?>
                                    <div class="movie-card">
                                        <a href="index.php?page=detail&id=<?= $rec['id'] ?>&type=<?= $type ?>">
                                            <img src="<?= getPosterUrl($rec['poster_path'] ?? '') ?>" alt="<?= htmlspecialchars($rec[$title_field] ?? '') ?>" class="movie-poster">
                                        </a>
                                        <div class="movie-info">
                                            <h4 class="movie-title"><?= htmlspecialchars($rec[$title_field] ?? '') ?></h4>
                                            <div class="movie-meta">
                                                <span>⭐ <?= round($rec['vote_average'] ?? 0, 1) ?></span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        
                        <!-- Rating Section -->
                        <div class="rating-section">
                            <div class="rating-header">
                                <h3><i class="fas fa-star"></i> User Ratings</h3>
                                <div class="average-rating">
                                    <div class="average-stars">
                                        <?php 
                                        $avg = round($avgRating['avg_rating'] ?? 0, 1);
                                        for ($i = 1; $i <= 5; $i++): 
                                        ?>
                                            <i class="fas fa-star" style="color: <?= $i <= $avg ? '#ffc107' : '#444' ?>"></i>
                                        <?php endfor; ?>
                                    </div>
                                    <span class="rating-count">(<?= $avgRating['total_ratings'] ?? 0 ?> ratings)</span>
                                </div>
                            </div>
                            
                            <!-- Rating Form -->
                            <form method="POST" class="rating-form">
                                <input type="hidden" name="movie_id" value="<?= $movie_id ?>">
                                <input type="hidden" name="type" value="<?= $type ?>">
                                <?php if ($type === 'tv'): ?>
                                    <input type="hidden" name="season" value="<?= $season ?>">
                                    <input type="hidden" name="episode" value="<?= $episode ?>">
                                <?php endif; ?>
                                
                                <h4 style="margin-bottom: 15px;">Your Rating</h4>
                                
                                <div class="star-rating">
                                    <?php for ($i = 5; $i >= 1; $i--): ?>
                                        <input type="radio" id="star<?= $i ?>" name="rating" value="<?= $i ?>" <?= ($userRating && isset($userRating['rating']) && $userRating['rating'] == $i) ? 'checked' : '' ?> required>
                                        <label for="star<?= $i ?>"><i class="fas fa-star"></i></label>
                                    <?php endfor; ?>
                                </div>
                                
                                <textarea name="review" class="review-textarea" rows="3" placeholder="Write your review (optional)..."><?= htmlspecialchars($userRating['review'] ?? '') ?></textarea>
                                
                                <button type="submit" name="submit_rating" class="btn btn-primary">Submit Rating</button>
                            </form>
                            
                            <!-- All Ratings -->
                            <div style="margin-top: 30px;">
                                <h4 style="margin-bottom: 15px;">All Reviews</h4>
                                <?php if (empty($allRatings)): ?>
                                    <div class="no-ratings">No ratings yet. Be the first to rate!</div>
                                <?php else: ?>
                                    <?php foreach ($allRatings as $rating): ?>
                                        <div class="rating-item">
                                            <div class="rating-user">
                                                <div class="rating-user-stars">
                                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                                        <i class="fas fa-star" style="color: <?= $i <= ($rating['rating'] ?? 0) ? '#ffc107' : '#444' ?>"></i>
                                                    <?php endfor; ?>
                                                </div>
                                                <span class="rating-date"><?= isset($rating['created_at']) ? date('M d, Y', strtotime($rating['created_at'])) : 'N/A' ?></span>
                                            </div>
                                            <?php if (!empty($rating['review'])): ?>
                                                <div class="rating-review">"<?= htmlspecialchars($rating['review']) ?>"</div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
            <?php endif; ?>
        
        <?php elseif ($page === 'search' && isset($_GET['query'])): ?>
            <?php
            $query = trim($_GET['query']);
            $searchResults = [];
            
            if (!empty($query)) {
                $searchResults = getTMDBData('/search/movie', ['query' => $query]);
            }
            ?>
            
            <main class="container" style="padding-top: 100px;">
                <h1 class="section-title">Search Results for "<?= htmlspecialchars($query) ?>"</h1>
                
                <?php if (empty($query)): ?>
                    <div style="text-align: center; padding: 50px 0;">
                        <p style="font-size: 18px; color: #aaa;">Please enter a search term</p>
                    </div>
                <?php elseif (isset($searchResults['error']) || empty($searchResults['results'])): ?>
                    <div style="text-align: center; padding: 50px 0;">
                        <p style="font-size: 18px; color: #aaa;">No results found for "<?= htmlspecialchars($query) ?>"</p>
                    </div>
                <?php else: ?>
                    <div class="movie-grid">
                        <?php foreach ($searchResults['results'] as $movie): ?>
                            <div class="movie-card">
                                <a href="index.php?page=detail&id=<?= $movie['id'] ?>&type=movie">
                                    <img src="<?= getPosterUrl($movie['poster_path'] ?? '') ?>" alt="<?= htmlspecialchars($movie['title'] ?? '') ?>" class="movie-poster">
                                </a>
                                <div class="movie-info">
                                    <h3 class="movie-title"><?= htmlspecialchars($movie['title'] ?? '') ?></h3>
                                    <div class="movie-meta">
                                        <span><?= isset($movie['release_date']) ? substr($movie['release_date'], 0, 4) : 'N/A' ?></span>
                                        <span>⭐ <?= isset($movie['vote_average']) ? round($movie['vote_average'], 1) : 'N/A' ?></span>
                                    </div>
                                    <?php if (in_array($movie['id'], $myList)): ?>
                                        <a href="index.php?remove_from_list=<?= $movie['id'] ?>&page=search&query=<?= urlencode($query) ?>" class="my-list-btn">
                                            <i class="fas fa-check"></i> Remove from List
                                        </a>
                                    <?php else: ?>
                                        <a href="index.php?add_to_list=1&movie_id=<?= $movie['id'] ?>&page=search&query=<?= urlencode($query) ?>" class="my-list-btn">
                                            <i class="fas fa-plus"></i> Add to List
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </main>
        <?php endif; ?>

        <!-- Play Movie Modal -->
        <div id="playModal">
            <div>
                <button onclick="closeModal()">&times;</button>
                
                <!-- Server selector in modal -->
                <select id="modalServerSelect" onchange="changeModalServer()">
                    <?php foreach ($streaming_sources as $key => $source): ?>
                        <option value="<?= $key ?>"><?= htmlspecialchars($source['name']) ?> (<?= $source['quality'][0] ?>)</option>
                    <?php endforeach; ?>
                </select>
                
                <iframe id="playerFrame" allowfullscreen allow="autoplay; encrypted-media"></iframe>
            </div>
        </div>
    <?php endif; ?>

    <script>
        // Toggle user dropdown
        function toggleUserMenu() {
            const dropdown = document.getElementById('userDropdown');
            if (dropdown) {
                if (dropdown.style.display === 'block') {
                    dropdown.style.display = 'none';
                } else {
                    dropdown.style.display = 'block';
                }
            }
        }
        
        // Close dropdown when clicking outside
        window.addEventListener('click', function(event) {
            const dropdown = document.getElementById('userDropdown');
            const menuBtn = document.querySelector('.user-menu-btn');
            
            if (dropdown && menuBtn && !menuBtn.contains(event.target) && !dropdown.contains(event.target)) {
                dropdown.style.display = 'none';
            }
        });
        
        // Store streaming sources for modal
        const streamingSources = <?= json_encode($streaming_sources ?? []) ?>;
        let currentMovieId = null;
        let currentType = null;
        let currentSeason = 1;
        let currentEpisode = 1;
        
        // Play button functionality
        document.querySelectorAll('.play-button').forEach(btn => {
            btn.addEventListener('click', function() {
                currentMovieId = this.dataset.id;
                currentType = this.dataset.type;
                currentSeason = parseInt(this.dataset.season) || 1;
                currentEpisode = parseInt(this.dataset.episode) || 1;
                
                const server = this.dataset.server || 'vidsrc';
                playOnServer(currentMovieId, currentType, server, currentSeason, currentEpisode);
            });
        });
        
        function playOnServer(movieId, type, server, season = 1, episode = 1) {
            const modal = document.getElementById('playModal');
            const player = document.getElementById('playerFrame');
            
            if (!streamingSources[server]) {
                alert('Server not available');
                return;
            }
            
            let url = '';
            if (type === 'movie') {
                url = streamingSources[server].url.replace('{id}', movieId);
            } else {
                url = streamingSources[server].tv_url
                    .replace('{id}', movieId)
                    .replace('{season}', season)
                    .replace('{episode}', episode);
            }
            
            // Set modal server selector
            const serverSelect = document.getElementById('modalServerSelect');
            if (serverSelect) {
                serverSelect.value = server;
            }
            
            modal.style.display = 'block';
            player.src = url;
            
            // Prevent body scrolling
            document.body.style.overflow = 'hidden';
        }
        
        function changeModalServer() {
            const server = document.getElementById('modalServerSelect').value;
            playOnServer(currentMovieId, currentType, server, currentSeason, currentEpisode);
        }
        
        function closeModal() {
            const modal = document.getElementById('playModal');
            const player = document.getElementById('playerFrame');
            modal.style.display = 'none';
            player.src = 'about:blank';
            document.body.style.overflow = 'auto';
        }
        
        // Season change function
        function changeSeason(season) {
            window.location.href = `index.php?page=detail&id=<?= $movie_id ?? 0 ?>&type=tv&season=${season}&episode=1`;
        }
        
        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
            }
        });
        
        // Click outside to close modal
        const modal = document.getElementById('playModal');
        if (modal) {
            modal.addEventListener('click', function(e) {
                if (e.target === this) {
                    closeModal();
                }
            });
        }
        
        // Navbar scroll effect
        window.addEventListener('scroll', function() {
            const header = document.querySelector('header');
            if (header) {
                if (window.scrollY > 50) {
                    header.style.backgroundColor = '#141414';
                } else {
                    header.style.backgroundColor = 'rgba(0, 0, 0, 0.8)';
                }
            }
        });

        // My List button animation
        document.querySelectorAll('.my-list-btn, .btn-secondary').forEach(btn => {
            btn.addEventListener('click', function(e) {
                const icon = this.querySelector('i');
                if (icon) {
                    const originalClass = icon.className;
                    icon.className = 'fas fa-spinner fa-spin';
                    
                    setTimeout(() => {
                        icon.className = originalClass;
                    }, 1000);
                }
            });
        });

        // Focus search input when pressing Ctrl+K
        document.addEventListener('keydown', function(e) {
            if (e.ctrlKey && e.key === 'k') {
                e.preventDefault();
                const searchInput = document.querySelector('.search-container input');
                if (searchInput) {
                    searchInput.focus();
                }
            }
        });
    </script>
</body>
</html>