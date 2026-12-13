<?php
header("Content-Type: application/json; charset=utf-8");
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

$host = "127.0.0.1";
$user = "root";
$pass = ""; // если у root задан пароль — укажи его здесь
$db   = "school_library";

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(["error" => "Ошибка подключения к БД: " . $conn->connect_error], JSON_UNESCAPED_UNICODE);
    exit;
}
$conn->set_charset("utf8mb4");

$method = $_SERVER["REQUEST_METHOD"];

if ($method === "GET") {
    $res = $conn->query("SELECT * FROM books ORDER BY popularity DESC");
    $books = [];
    while ($row = $res->fetch_assoc()) {
        $row["id"] = (int)$row["id"];
        $row["popularity"] = (int)$row["popularity"];
        $row["is_electronic"] = (bool)$row["is_electronic"];
        $row["available_copies"] = (int)$row["available_copies"];
        $row["overdue_days"] = (int)$row["overdue_days"];
        $books[] = $row;
    }
    echo json_encode($books, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === "POST") {
    $raw = file_get_contents("php://input");
    $data = json_decode($raw, true);

    $readerName = trim($data["reader_name"] ?? "");
    $ticketNo   = trim($data["ticket_no"] ?? "");
    $bookId     = (int)($data["book_id"] ?? 0);
    $days       = (int)($data["days"] ?? 0);

    if (mb_strlen($readerName) < 2 || mb_strlen($ticketNo) < 2 || $bookId <= 0 || $days < 1 || $days > 30) {
        http_response_code(400);
        echo json_encode(["error" => "Проверьте корректность полей формы"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt = $conn->prepare("SELECT title, available_copies FROM books WHERE id = ?");
    $stmt->bind_param("i", $bookId);
    $stmt->execute();
    $bookRes = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$bookRes || (int)$bookRes["available_copies"] <= 0) {
        http_response_code(400);
        echo json_encode(["error" => "Книга не найдена или нет доступных экземпляров"], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $ins = $conn->prepare("INSERT INTO bookings (reader_name, ticket_no, book_id, days) VALUES (?, ?, ?, ?)");
    $ins->bind_param("ssii", $readerName, $ticketNo, $bookId, $days);
    $ins->execute();
    $ins->close();

    $upd = $conn->prepare("UPDATE books SET available_copies = available_copies - 1 WHERE id = ?");
    $upd->bind_param("i", $bookId);
    $upd->execute();
    $upd->close();

    echo json_encode([
        "ok" => true,
        "message" => "Бронь сохранена в БД для " . $readerName . " («" . $bookRes["title"] . "», " . $days . " дн.)"
    ], JSON_UNESCAPED_UNICODE);
    exit;
}