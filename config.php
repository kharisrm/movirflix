<?php
// ===================== config.php =====================
// File konfigurasi database dan fungsi authentication

// ===================== DATABASE CONFIGURATION =====================
$host = 'localhost';
$user = 'root';
$pass = '';
$db = 'movieflix';

try {
    $conn = new PDO("mysql:host=$host;dbname=$db", $user, $pass);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // HAPUS BARIS INI - Jangan drop tabel setiap kali!
    // $conn->exec("DROP TABLE IF EXISTS user_favorites");
    // $conn->exec("DROP TABLE IF EXISTS user_ratings");
    // $conn->exec("DROP TABLE IF EXISTS user_history");
    // $conn->exec("DROP TABLE IF EXISTS users");
    
    // Gunakan CREATE TABLE IF NOT EXISTS agar tidak menghapus data yang sudah ada
    $conn->exec("CREATE TABLE IF NOT EXISTS users (
        user_id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) UNIQUE NOT NULL,
        email VARCHAR(100) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        full_name VARCHAR(100),
        avatar VARCHAR(255),
        cookie_token VARCHAR(255),
        token_expiry TIMESTAMP NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        last_login TIMESTAMP NULL,
        is_active BOOLEAN DEFAULT TRUE
    )");
    
    $conn->exec("CREATE TABLE IF NOT EXISTS user_favorites (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        movie_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
        UNIQUE KEY unique_favorite (user_id, movie_id)
    )");
    
    $conn->exec("CREATE TABLE IF NOT EXISTS user_ratings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        movie_id INT NOT NULL,
        rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
        review TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
        UNIQUE KEY unique_rating (user_id, movie_id)
    )");
    
    $conn->exec("CREATE TABLE IF NOT EXISTS user_history (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        movie_id INT NOT NULL,
        movie_title VARCHAR(255),
        poster_path VARCHAR(500),
        watched_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
        UNIQUE KEY unique_history (user_id, movie_id)
    )");
    
    // Create default admin user only if not exists
    $admin_password = password_hash('admin123', PASSWORD_DEFAULT);
    $conn->exec("INSERT IGNORE INTO users (username, email, password, full_name) 
                 VALUES ('admin', 'admin@movieflix.com', '$admin_password', 'Administrator')");
    
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// ===================== USER AUTHENTICATION FUNCTIONS =====================

/**
 * Check if user is logged in
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && $_SESSION['user_id'] > 0;
}

/**
 * Get current logged in user data
 */
function getCurrentUser($conn) {
    if (!isLoggedIn()) {
        return null;
    }
    
    try {
        $stmt = $conn->prepare("SELECT user_id, username, email, full_name, avatar, created_at, last_login FROM users WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error getting current user: " . $e->getMessage());
        return null;
    }
}

/**
 * Login user
 */
function loginUser($conn, $username, $password, $remember = false) {
    try {
        $stmt = $conn->prepare("SELECT user_id, username, email, password, full_name FROM users WHERE (username = ? OR email = ?) AND is_active = 1");
        $stmt->execute([$username, $username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = $user['username'];
            
            // Update last login
            $stmt = $conn->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
            $stmt->execute([$user['user_id']]);
            
            // Handle "remember me"
            if ($remember) {
                $token = bin2hex(random_bytes(32));
                $expiry = date('Y-m-d H:i:s', strtotime('+30 days'));
                
                $stmt = $conn->prepare("UPDATE users SET cookie_token = ?, token_expiry = ? WHERE user_id = ?");
                $stmt->execute([$token, $expiry, $user['user_id']]);
                
                setcookie('movieflix_remember', $token, time() + (86400 * 30), '/', '', false, true);
            }
            
            return ['success' => true, 'user' => $user];
        }
        
        return ['success' => false, 'error' => 'Invalid username/email or password'];
    } catch(PDOException $e) {
        error_log("Login error: " . $e->getMessage());
        return ['success' => false, 'error' => 'Login failed: ' . $e->getMessage()];
    }
}

/**
 * Register new user
 */
function registerUser($conn, $username, $email, $password, $full_name = '') {
    // Validate input
    if (strlen($username) < 3) {
        return ['success' => false, 'error' => 'Username must be at least 3 characters'];
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'error' => 'Invalid email format'];
    }
    
    if (strlen($password) < 6) {
        return ['success' => false, 'error' => 'Password must be at least 6 characters'];
    }
    
    // Check if username or email already exists
    try {
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        
        if ($stmt->fetch()) {
            return ['success' => false, 'error' => 'Username or email already exists'];
        }
        
        // Hash password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        // Insert new user
        $stmt = $conn->prepare("INSERT INTO users (username, email, password, full_name) VALUES (?, ?, ?, ?)");
        $stmt->execute([$username, $email, $hashed_password, $full_name]);
        
        $user_id = $conn->lastInsertId();
        
        // Auto login after registration
        $_SESSION['user_id'] = $user_id;
        $_SESSION['username'] = $username;
        
        return ['success' => true, 'user_id' => $user_id];
        
    } catch(PDOException $e) {
        error_log("Registration error: " . $e->getMessage());
        return ['success' => false, 'error' => 'Registration failed: ' . $e->getMessage()];
    }
}

/**
 * Logout user
 */
function logoutUser() {
    global $conn;
    
    if (isset($_SESSION['user_id'])) {
        // Clear remember me token from database
        if (isset($_COOKIE['movieflix_remember'])) {
            try {
                $stmt = $conn->prepare("UPDATE users SET cookie_token = NULL, token_expiry = NULL WHERE user_id = ?");
                $stmt->execute([$_SESSION['user_id']]);
            } catch(PDOException $e) {
                // Ignore errors
                error_log("Logout error: " . $e->getMessage());
            }
        }
    }
    
    // Clear session
    $_SESSION = array();
    
    // Destroy session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    session_destroy();
    
    // Clear remember me cookie
    setcookie('movieflix_remember', '', time() - 3600, '/');
}

/**
 * Check for remember me cookie
 */
function checkRememberMe($conn) {
    if (!isset($_SESSION['user_id']) && isset($_COOKIE['movieflix_remember'])) {
        $token = $_COOKIE['movieflix_remember'];
        
        try {
            $stmt = $conn->prepare("SELECT user_id, username FROM users WHERE cookie_token = ? AND token_expiry > NOW()");
            $stmt->execute([$token]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user) {
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['username'] = $user['username'];
                return true;
            }
        } catch(PDOException $e) {
            error_log("Remember me error: " . $e->getMessage());
            // Token invalid, clear cookie
            setcookie('movieflix_remember', '', time() - 3600, '/');
        }
    }
    return false;
}

// Check remember me on each page load
checkRememberMe($conn);

// ===================== USER DATA FUNCTIONS =====================

/**
 * Get user's favorite movies
 */
function getUserFavorites($conn, $user_id) {
    if (!$user_id) return [];
    
    try {
        $stmt = $conn->prepare("SELECT movie_id FROM user_favorites WHERE user_id = ? ORDER BY created_at DESC");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch(PDOException $e) {
        error_log("Error getting favorites: " . $e->getMessage());
        return [];
    }
}

/**
 * Get user's watch history
 */
function getUserHistory($conn, $user_id, $limit = 20) {
    if (!$user_id) return [];
    
    try {
        $stmt = $conn->prepare("SELECT * FROM user_history WHERE user_id = ? ORDER BY watched_at DESC LIMIT ?");
        $stmt->execute([$user_id, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error getting history: " . $e->getMessage());
        return [];
    }
}

/**
 * Get user's rating for a movie
 */
function getUserRating($conn, $user_id, $movie_id) {
    if (!$user_id) return null;
    
    try {
        $stmt = $conn->prepare("SELECT rating, review FROM user_ratings WHERE user_id = ? AND movie_id = ?");
        $stmt->execute([$user_id, $movie_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error getting user rating: " . $e->getMessage());
        return null;
    }
}

/**
 * Add movie to favorites
 */
function addToFavorites($conn, $user_id, $movie_id) {
    if (!$user_id) {
        error_log("addToFavorites: user_id is empty");
        return false;
    }
    
    try {
        $stmt = $conn->prepare("INSERT IGNORE INTO user_favorites (user_id, movie_id) VALUES (?, ?)");
        $result = $stmt->execute([$user_id, $movie_id]);
        
        if ($result) {
            error_log("Successfully added movie $movie_id to favorites for user $user_id");
        } else {
            error_log("Failed to add movie $movie_id to favorites for user $user_id");
        }
        
        return $result;
    } catch(PDOException $e) {
        error_log("Error adding to favorites: " . $e->getMessage());
        return false;
    }
}

/**
 * Remove movie from favorites
 */
function removeFromFavorites($conn, $user_id, $movie_id) {
    if (!$user_id) {
        error_log("removeFromFavorites: user_id is empty");
        return false;
    }
    
    try {
        $stmt = $conn->prepare("DELETE FROM user_favorites WHERE user_id = ? AND movie_id = ?");
        $result = $stmt->execute([$user_id, $movie_id]);
        
        if ($result) {
            error_log("Successfully removed movie $movie_id from favorites for user $user_id");
        } else {
            error_log("Failed to remove movie $movie_id from favorites for user $user_id");
        }
        
        return $result;
    } catch(PDOException $e) {
        error_log("Error removing from favorites: " . $e->getMessage());
        return false;
    }
}

/**
 * Save user rating
 */
function saveRating($conn, $user_id, $movie_id, $rating, $review = '') {
    if (!$user_id) {
        error_log("saveRating: user_id is empty");
        return false;
    }
    
    try {
        $stmt = $conn->prepare("INSERT INTO user_ratings (user_id, movie_id, rating, review) 
                                VALUES (?, ?, ?, ?) 
                                ON DUPLICATE KEY UPDATE 
                                rating = VALUES(rating), 
                                review = VALUES(review)");
        $result = $stmt->execute([$user_id, $movie_id, $rating, $review]);
        
        if ($result) {
            error_log("Successfully saved rating for movie $movie_id by user $user_id");
        } else {
            error_log("Failed to save rating for movie $movie_id by user $user_id");
        }
        
        return $result;
    } catch(PDOException $e) {
        error_log("Error saving rating: " . $e->getMessage());
        return false;
    }
}

/**
 * Save to watch history
 */
function saveToHistory($conn, $user_id, $movie_id, $movie_title, $poster_path) {
    if (!$user_id) {
        error_log("saveToHistory: user_id is empty");
        return false;
    }
    
    try {
        $stmt = $conn->prepare("INSERT INTO user_history (user_id, movie_id, movie_title, poster_path) 
                                VALUES (?, ?, ?, ?) 
                                ON DUPLICATE KEY UPDATE watched_at = CURRENT_TIMESTAMP");
        $result = $stmt->execute([$user_id, $movie_id, $movie_title, $poster_path]);
        
        if ($result) {
            error_log("Successfully saved history for movie $movie_id by user $user_id");
        } else {
            error_log("Failed to save history for movie $movie_id by user $user_id");
        }
        
        return $result;
    } catch(PDOException $e) {
        error_log("Error saving history: " . $e->getMessage());
        return false;
    }
}
?>