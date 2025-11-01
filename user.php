<?php
// --- CONFIGURATION ---
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
error_reporting(E_ALL);
ini_set('display_errors', 1);


// Database Credentials
$host = "localhost";
$user = "root";
$pass = "";
$dbname = "librarydb";

// Establish connection
$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    echo json_encode(["error" => "Database connection failed: " . $conn->connect_error]);
    exit;
}

// --- Helper: Send JSON Response ---
function respond($data) {
    echo json_encode($data);
    exit;
}

// --- Helper: Log activity ---
function log_activity($conn, $details) {
    $stmt = $conn->prepare("INSERT INTO logs (details, timestamp) VALUES (?, NOW())");
    $stmt->bind_param("s", $details);
    $stmt->execute();
    $stmt->close();
}

// Get requested action
$action = $_GET['action'] ?? '';


// ----------------------------------------------------
// 1️⃣ GET USER PROFILE
// ----------------------------------------------------
if ($action === 'get_user' && isset($_GET['username'])) {
    $username = $conn->real_escape_string($_GET['username']);
    $stmt = $conn->prepare("SELECT username, email, role FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    respond(["user" => $user ?: []]);
}


// ----------------------------------------------------
// 2️⃣ GET USER TRANSACTIONS
// ----------------------------------------------------
if ($action === 'get_user_transactions' && isset($_GET['username'])) {
    $username = $conn->real_escape_string($_GET['username']);
    $stmt = $conn->prepare("
        SELECT id, book_title, issue_date, due_date, status 
        FROM transactions 
        WHERE username = ? 
        ORDER BY issue_date DESC
    ");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $transactions = [];
    while ($row = $result->fetch_assoc()) {
        $transactions[] = $row;
    }
    $stmt->close();
    respond(["transactions" => $transactions]);
}


// ----------------------------------------------------
// 3️⃣ GET USER FINES (FIXED)
// ----------------------------------------------------
if ($action === 'get_user_fines' && isset($_GET['username'])) {
    $username = $conn->real_escape_string($_GET['username']);

    // ✅ Make sure fines table has a username column
    $stmt = $conn->prepare("
        SELECT id, amount, reason, status, created_at, paid_at 
        FROM fines 
        WHERE username = ? 
        ORDER BY created_at DESC
    ");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    $fines = [];
    while ($row = $result->fetch_assoc()) {
        $fines[] = $row;
    }
    $stmt->close();

    respond(["fines" => $fines]);
}


// ----------------------------------------------------
// 4️⃣ GET USER ACTIVITY (includes fines updates)
// ----------------------------------------------------
if ($action === 'get_user_activity' && isset($_GET['username'])) {
    $username_like = '%' . $conn->real_escape_string($_GET['username']) . '%';

    $stmt = $conn->prepare("
        SELECT id, details, timestamp AS created_at 
        FROM logs 
        WHERE details LIKE ? 
        ORDER BY timestamp DESC 
        LIMIT 20
    ");
    $stmt->bind_param("s", $username_like);
    $stmt->execute();
    $result = $stmt->get_result();

    $logs = [];
    while ($row = $result->fetch_assoc()) {
        $logs[] = $row;
    }
    $stmt->close();

    respond(["logs" => $logs]);
}


// ----------------------------------------------------
// 5️⃣ PAY FINE (M-Pesa Simulation)
// ----------------------------------------------------
if ($action === 'pay_fine' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents("php://input"), true);
    $username = $conn->real_escape_string($data['username'] ?? '');
    $fine_id = intval($data['fine_id'] ?? 0);
    $phone = $conn->real_escape_string($data['phone'] ?? '');

    if (!$fine_id || !$username || !preg_match('/^\+254\d{9}$/', $phone)) {
        respond(["error" => "Invalid fine ID or phone number format (+254XXXXXXXX)"]);
    }

    // ✅ Only allow user’s own fines to be updated
    $stmt = $conn->prepare("
        UPDATE fines 
        SET status = 'paid', paid_at = NOW() 
        WHERE id = ? AND username = ? AND status = 'unpaid'
    ");
    $stmt->bind_param("is", $fine_id, $username);

    if ($stmt->execute() && $stmt->affected_rows > 0) {
        log_activity($conn, "Fine ID {$fine_id} paid by {$username}.");
        respond(["message" => "Payment request successful. Confirm on your phone."]);
    } else {
        respond(["error" => "Failed to update fine status. It might already be paid or incorrect."]);
    }
}


// ----------------------------------------------------
// 6️⃣ ADMIN: GET ALL USERS
// ----------------------------------------------------
if ($action === 'get_all_users') {
    $sql = "SELECT username, role FROM users ORDER BY username ASC";
    $res = $conn->query($sql);
    $users = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $users[] = $row;
        }
    }
    respond(["users" => $users]);
}


// ----------------------------------------------------
// 🔚 DEFAULT FALLBACK
// ----------------------------------------------------
respond(["error" => "Invalid action or request"]);

$conn->close();
?>
