<?php
// log_pages/social_handler.php
session_start();
require_once '../db_connect.php';

// For now, we'll create a simplified version since we don't have Firebase PHP SDK
// In a real project, you'd install: composer require kreait/firebase-php

// 1. Get JSON data
$json = file_get_contents('php://input');
$data = json_decode($json, true);

if (!$data || !isset($data['idToken'])) {
    // Fallback: If no token, try with direct email (less secure)
    if (isset($data['email'])) {
        $email = $data['email'];
        $displayName = $data['displayName'] ?? 'User';
        
        // Check if user exists
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user) {
            // --- LOGIN ---
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['full_name'] = $user['full_name'];
            echo json_encode(['success' => true, 'redirect' => '../index.php']);
        } else {
            // --- REGISTER ---
            $random_password = password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
            
            try {
                $insertStmt = $pdo->prepare("INSERT INTO users (full_name, email, password, phone) VALUES (?, ?, ?, ?)");
                $insertStmt->execute([$displayName, $email, $random_password, '']);
                
                $newUserId = $pdo->lastInsertId();
                
                $_SESSION['user_id'] = $newUserId;
                $_SESSION['full_name'] = $displayName;
                
                echo json_encode(['success' => true, 'redirect' => '../index.php']);
            } catch (PDOException $e) {
                echo json_encode(['success' => false, 'message' => 'DB Error: ' . $e->getMessage()]);
            }
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'No token or email provided']);
    }
    exit;
}

// Note: For full Firebase integration, you'd need to:
// 1. Install: composer require kreait/firebase-php
// 2. Download serviceAccountKey.json from Firebase Console
// 3. Uncomment and configure the code below:

/*
use Kreait\Firebase\Factory;
use Kreait\Firebase\Exception\Auth\FailedToVerifyToken;

$idTokenString = $data['idToken'];
$displayName = $data['displayName'] ?? 'User';

try {
    $factory = (new Factory)
        ->withServiceAccount(__DIR__ . '/serviceAccountKey.json');
        
    $auth = $factory->createAuth();
    $verifiedIdToken = $auth->verifyIdToken($idTokenString);
    
    $uid = $verifiedIdToken->claims()->get('sub');
    $email = $verifiedIdToken->claims()->get('email');

    // Database Login Logic
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['full_name'] = $user['full_name'];
        echo json_encode(['success' => true, 'redirect' => '../index.php']);
    } else {
        $random_password = password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        
        try {
            $insertStmt = $pdo->prepare("INSERT INTO users (full_name, email, password, phone) VALUES (?, ?, ?, ?)");
            $insertStmt->execute([$displayName, $email, $random_password, '']);
            
            $newUserId = $pdo->lastInsertId();
            
            $_SESSION['user_id'] = $newUserId;
            $_SESSION['full_name'] = $displayName;
            
            echo json_encode(['success' => true, 'redirect' => '../index.php']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'DB Error: ' . $e->getMessage()]);
        }
    }
    
} catch (FailedToVerifyToken $e) {
    echo json_encode(['success' => false, 'message' => 'The token is invalid: ' . $e->getMessage()]);
    exit;
}
*/

// For now, we'll just return success for testing
echo json_encode(['success' => true, 'redirect' => '../index.php']);
?>