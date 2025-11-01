<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");
include "db.php";

$input = json_decode(file_get_contents("php://input"), true);
$action = $_GET["action"] ?? "";

if ($action === "borrow") {
    $user_id = $input["user_id"];
    $book_id = $input["book_id"];
    $date = date("Y-m-d");

    $stmt = $conn->prepare("INSERT INTO borrowed_books (user_id, book_id, borrow_date, status) VALUES (?, ?, ?, 'borrowed')");
    $stmt->bind_param("iis", $user_id, $book_id, $date);
    if ($stmt->execute()) {
        $conn->query("UPDATE books SET available = 0 WHERE id = $book_id");
        echo json_encode(["status" => "success", "message" => "Book borrowed"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to borrow"]);
    }
}

if ($action === "return") {
    $borrow_id = $input["borrow_id"];
    $book_id = $input["book_id"];
    $date = date("Y-m-d");

    $stmt = $conn->prepare("UPDATE borrowed_books SET status='returned', return_date=? WHERE id=?");
    $stmt->bind_param("si", $date, $borrow_id);
    if ($stmt->execute()) {
        $conn->query("UPDATE books SET available = 1 WHERE id = $book_id");
        echo json_encode(["status" => "success", "message" => "Book returned"]);
    } else {
        echo json_encode(["status" => "error", "message" => "Failed to return"]);
    }
}
?>
