<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Content-Type: application/json");

session_start();

// Database connection
$conn = new mysqli("localhost", "root", "", "librarydb");
if ($conn->connect_error) {
    echo json_encode(["status" => "error", "message" => "Database connection failed"]);
    exit;
}

// Handle preflight request
if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit();
}

// Get JSON input
$input = json_decode(file_get_contents("php://input"), true);

if (!isset($input["email"]) || !isset($input["password"])) {
    echo json_encode(["status" => "error", "message" => "Missing fields"]);
    exit;
}

$email = trim($input["email"]);
$password = trim($input["password"]);

if ($email === "" || $password === "") {
    echo json_encode(["status" => "error", "message" => "All fields are required"]);
    exit;
}

// Prepare SQL to prevent injection
$stmt = $conn->prepare("SELECT username, email, password, role FROM users WHERE email = ?");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 1) {
    $user = $result->fetch_assoc();

    // Verify hashed password
    if (password_verify($password, $user["password"])) {
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];

        // Determine redirect route based on role
        $redirect = "";
        if ($user['role'] === 'admin') {
            $redirect = '/admin-dashboard';
        } else {
            $redirect = '/user-dashboard?username=' . urlencode($user['username']);
        }

        echo json_encode([
            "status" => "success",
            "message" => "Login successful",
            "user" => [
                "username" => $user["username"],
                "email" => $user["email"],
                "role" => $user["role"]
            ],
            "redirect" => $redirect
        ]);
    } else {
        echo json_encode(["status" => "error", "message" => "Invalid password"]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "Invalid email"]);
}

// Close connection
$stmt->close();
$conn->close();
?>
