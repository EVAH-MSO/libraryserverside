<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

include "db.php"; // Make sure db.php creates $conn = new mysqli(...);

$input = json_decode(file_get_contents("php://input"), true);

// 🧩 Validate input fields
if (!isset($input["username"], $input["email"], $input["password"])) {
    echo json_encode(["status" => "error", "message" => "Missing required fields"]);
    exit;
}

$username = trim($input["username"]);
$email = trim($input["email"]);
$password = trim($input["password"]);
$role = isset($input["role"]) && in_array($input["role"], ["admin", "user"]) ? $input["role"] : "user"; 
// ✅ Default role = 'user' (prevents role spoofing)

// 🧩 Validate data
if ($username === "" || $email === "" || $password === "") {
    echo json_encode(["status" => "error", "message" => "All fields are required"]);
    exit;
}

// ✅ Hash password
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

// 🧩 Check if email exists
$check = $conn->prepare("SELECT id FROM users WHERE email = ?");
$check->bind_param("s", $email);
$check->execute();
$check->store_result();

if ($check->num_rows > 0) {
    echo json_encode(["status" => "error", "message" => "Email already exists"]);
    $check->close();
    $conn->close();
    exit;
}

// 🧩 Insert new user
$stmt = $conn->prepare("INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)");
$stmt->bind_param("ssss", $username, $email, $hashedPassword, $role);

if ($stmt->execute()) {
    echo json_encode([
        "status" => "success",
        "message" => "Registration successful",
        "user" => [
            "id" => $stmt->insert_id,
            "username" => $username,
            "email" => $email,
            "role" => $role
        ]
    ]);
} else {
    echo json_encode(["status" => "error", "message" => "Registration failed. Try again."]);
}

$stmt->close();
$conn->close();
?>
