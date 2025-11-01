<?php
// --- CONFIG ---
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
error_reporting(0);

$host = "localhost";
$user = "root";
$pass = "";
$dbname = "librarydb"; // ✅ your actual DB name

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    echo json_encode(["error" => "Database connection failed: " . $conn->connect_error]);
    exit;
}

$action = $_GET['action'] ?? '';

function respond($data) {
    echo json_encode($data);
    exit;
}

// New helper function to log activity
function log_activity($conn, $details) {
    $stmt = $conn->prepare("INSERT INTO logs (details, timestamp) VALUES (?, NOW())");
    $stmt->bind_param("s", $details);
    $stmt->execute();
    $stmt->close();
}


// -------------------------
// 🧱 GET BOOKS
// -------------------------
if ($action === 'get_books') {
    $sql = "SELECT id, title, author, category FROM books ORDER BY id DESC";
    $res = $conn->query($sql);

    $books = [];
    while ($row = $res->fetch_assoc()) {
        $books[] = $row;
    }

    respond(["books" => $books]);
}

// -------------------------
// 👥 GET USERS

if ($action === 'get_users') {
    // Include 'id' from the users table
    $sql = "SELECT id, username, email, role FROM users ORDER BY username ASC"; 
    $res = $conn->query($sql);

    $users = [];
    while ($row = $res->fetch_assoc()) {
        $users[] = $row;
    }

    respond(["users" => $users]);
}

// -------------------------
// 📜 GET LOGS
// -------------------------
if ($action === 'get_logs') {
    // Assuming a 'timestamp' column in your logs table for better sorting
    $sql = "SELECT id, details FROM logs ORDER BY timestamp DESC LIMIT 50";
    $res = $conn->query($sql);

    $logs = [];
    while ($row = $res->fetch_assoc()) {
        $logs[] = $row;
    }

    respond(["logs" => $logs]);
}

// -------------------------
// 🔄 GET TRANSACTIONS
// -------------------------
if ($action === 'get_transactions') {
    $sql = "SELECT id, username, book_title, issue_date, due_date, return_date, status FROM transactions ORDER BY id DESC LIMIT 50";
    $res = $conn->query($sql);

    $transactions = [];
    while ($row = $res->fetch_assoc()) {
        $transactions[] = $row;
    }

    respond(["transactions" => $transactions]);
}

// -------------------------
// ➕ ADD BOOK
// -------------------------
if ($action === 'add_book' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = $conn->real_escape_string($_POST['title']);
    $author = $conn->real_escape_string($_POST['author']);
    $category = $conn->real_escape_string($_POST['category']);
    $image = '';

    if (!empty($_FILES['image']['name'])) {
        $targetDir = "uploads/";
        if (!file_exists($targetDir)) mkdir($targetDir, 0777, true);
        $imageName = time() . "_" . basename($_FILES["image"]["name"]);
        $targetFile = $targetDir . $imageName;
        move_uploaded_file($_FILES["image"]["tmp_name"], $targetFile);
        $image = $imageName;
    }

    $sql = "INSERT INTO books (title, author, category, image) VALUES ('$title', '$author', '$category', '$image')";
    if ($conn->query($sql)) {
        log_activity($conn, "New book added: {$title} by {$author}"); // Log Activity
        respond(["success" => true, "message" => "Book added successfully"]);
    } else {
        respond(["error" => "Failed to add book"]);
    }
}

// -------------------------
// ❌ DELETE BOOK
// -------------------------
if ($action === 'delete_book' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $sql = "DELETE FROM books WHERE id=$id";
    if ($conn->query($sql)) {
        log_activity($conn, "Book with ID {$id} deleted."); // Log Activity
        respond(["success" => true, "message" => "Book deleted successfully"]);
    } else {
        respond(["error" => "Failed to delete book"]);
    }
}

// -------------------------
// ➕ ADD USER (MEMBER)
// -------------------------
if ($action === 'add_user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents("php://input"), true);
    $username = $conn->real_escape_string($data['username'] ?? '');
    $email = $conn->real_escape_string($data['email'] ?? '');
    $password_hash = password_hash($data['password'] ?? '', PASSWORD_DEFAULT); // Hash the password
    $role = $conn->real_escape_string($data['role'] ?? 'member'); 
    
    if (!$username || !$email || !$password_hash) {
        respond(["error" => "Missing username, email, or password"]);
    }

    $stmt = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $username, $email, $password_hash, $role);
    if ($stmt->execute()) {
        log_activity($conn, "Admin added new user: {$username} (Role: {$role})");
        respond(["success" => true, "message" => "User added successfully"]);
    } else {
        respond(["error" => "Failed to add user. User may already exist."]);
    }
}

// -------------------------
// 🗑️ DELETE USER
// -------------------------
if ($action === 'delete_user' && isset($_GET['username'])) {
    $username = $conn->real_escape_string($_GET['username']);
    
    // Optional: Prevent deleting admin
    $check_role_stmt = $conn->prepare("SELECT role FROM users WHERE username = ?");
    $check_role_stmt->bind_param("s", $username);
    $check_role_stmt->execute();
    $role_res = $check_role_stmt->get_result();
    $user = $role_res->fetch_assoc();
    $check_role_stmt->close();

    if ($user && $user['role'] === 'admin') {
         respond(["error" => "Cannot delete an admin account."]);
    }


    $stmt = $conn->prepare("DELETE FROM users WHERE username=?");
    $stmt->bind_param("s", $username);

    if ($stmt->execute()) {
        log_activity($conn, "Admin deleted user: {$username}");
        respond(["success" => true, "message" => "User deleted successfully"]);
    } else {
        respond(["error" => "Failed to delete user"]);
    }
}


// -------------------------
// 📖 ISSUE BOOK
// -------------------------

if ($action === "issue_book" && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents("php://input"), true);
    $username = $conn->real_escape_string($data['username'] ?? '');
    $book_title = $conn->real_escape_string($data['book_title'] ?? '');
    $due_date = $conn->real_escape_string($data['due_date'] ?? '');

    if (!$username || !$book_title || !$due_date) {
        respond(["error" => "Missing fields"]);
    }

    // Check if book is available (optional: implement an 'available' count in the books table)

    $stmt = $conn->prepare("INSERT INTO transactions (username, book_title, due_date, status) VALUES (?, ?, ?, 'issued')");
    $stmt->bind_param("sss", $username, $book_title, $due_date);
    if ($stmt->execute()) {
        log_activity($conn, "Book '{$book_title}' issued to {$username} (Due: {$due_date})"); // Log Activity
        respond(["message" => "Book issued successfully"]); 
    } else {
        respond(["error" => "Failed to issue book."]);
    }
}
    

// -------------------------
// 🔁 RETURN BOOK
// -------------------------
 if ($action === "return_book" && $_SERVER['REQUEST_METHOD'] === 'POST') { 
    $data = json_decode(file_get_contents("php://input"), true);
    $book_title = $conn->real_escape_string($data['book_title'] ?? '');

    if (!$book_title) {
        respond(["error" => "Book title required"]);
    }
    
    // Update the oldest *issued* transaction for this book
    $stmt = $conn->prepare("UPDATE transactions SET status='returned', return_date=NOW() WHERE book_title=? AND status='issued' ORDER BY issue_date ASC LIMIT 1"); 
    $stmt->bind_param("s", $book_title);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        log_activity($conn, "Book '{$book_title}' returned."); // Log Activity
        respond(["message" => "Book returned successfully"]);
    } else {
        respond(["error" => "Book not found or already returned."]);
    }
}


// -------------------------
// 💸 ISSUE FINE
// -------------------------
if ($action === "issue_fine" && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = json_decode(file_get_contents("php://input"), true);
    $username = $conn->real_escape_string($data['username'] ?? '');
    $amount = $conn->real_escape_string($data['amount'] ?? '');
    $reason = $conn->real_escape_string($data['reason'] ?? '');

    if (!$username || !$amount || !$reason) {
        respond(["error" => "All fine fields are required"]);
    }

    $stmt = $conn->prepare("INSERT INTO fines (username, amount, reason) VALUES (?, ?, ?)");
    $stmt->bind_param("sds", $username, $amount, $reason); 

    if ($stmt->execute()) {
        log_activity($conn, "Fine of {$amount} issued to {$username} for: {$reason}"); // Log Activity
        respond(["message" => "Fine issued successfully"]);
    } else {
        respond(["error" => "Failed to issue fine."]);
    }
}

// -------------------------
// ❓ DEFAULT FALLBACK
// -------------------------
respond(["error" => "Invalid action or request"]);

$conn->close();
?>