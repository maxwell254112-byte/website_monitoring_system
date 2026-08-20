<?php
/**
 * Session-based admin authentication
 */

if (session_status() === PHP_SESSION_NONE) {
    if (defined('SESSION_NAME')) {
        session_name(SESSION_NAME);
    }
    session_start();
}

function is_logged_in()
{
    return !empty($_SESSION['admin_id']);
}

function require_login()
{
    if (!is_logged_in()) {
        redirect('login.php');
    }
}

function current_admin()
{
    return [
        'id' => $_SESSION['admin_id'] ?? null,
        'username' => $_SESSION['admin_username'] ?? 'Admin',
    ];
}

function login_admin($admin)
{
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $admin['id'];
    $_SESSION['admin_username'] = $admin['username'];
}

function logout_admin()
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

function find_admin_by_username($username)
{
    global $conn;
    $stmt = $conn->prepare('SELECT id, username, password FROM admins WHERE username = ? LIMIT 1');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($admin) {
        return $admin;
    }

    $stmt = $conn->prepare('SELECT id, username, password FROM admins WHERE LOWER(username) = LOWER(?) LIMIT 1');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $admin = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $admin ?: null;
}

function update_admin_password($adminId, $plainPassword)
{
    global $conn;
    $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
    $stmt = $conn->prepare('UPDATE admins SET password = ? WHERE id = ?');
    $stmt->bind_param('si', $hash, $adminId);
    $stmt->execute();
    $stmt->close();
}

function admin_count()
{
    global $conn;
    try {
        $res = $conn->query('SELECT COUNT(*) AS c FROM admins');
        $row = $res ? $res->fetch_assoc() : null;
        return (int) ($row['c'] ?? 0);
    } catch (Throwable $e) {
        return 0;
    }
}

function create_admin($username, $plainPassword)
{
    global $conn;
    $hash = password_hash($plainPassword, PASSWORD_DEFAULT);
    $stmt = $conn->prepare('INSERT INTO admins (username, password) VALUES (?, ?)');
    $stmt->bind_param('ss', $username, $hash);
    $stmt->execute();
    $id = (int) $conn->insert_id;
    $stmt->close();
    return $id;
}
