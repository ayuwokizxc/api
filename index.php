<?php
// index.php

header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With, X-API-Key");

require_once 'config/Database.php';

// --- АУТЕНТИФИКАЦИЯ (остается без изменений) ---
function authenticate() {
    $headers = getallheaders();
    if (!isset($headers['X-API-Key'])) {
        http_response_code(401);
        echo json_encode(['message' => 'API Key is missing.']);
        exit();
    }

    $apiKey = $headers['X-API-Key'];

    $database = new Database();
    $db = $database->connect();

    $query = "SELECT * FROM api_keys WHERE api_key = :api_key AND is_active = 1";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':api_key', $apiKey);
    $stmt->execute();

    if ($stmt->rowCount() == 0) {
        http_response_code(401);
        echo json_encode(['message' => 'Unauthorized. Invalid or inactive API Key.']);
        exit();
    }
}

authenticate(); // Запускаем проверку ключа

// --- МАРШРУТИЗАЦИЯ ---
$method = $_SERVER['REQUEST_METHOD'];
$path = isset($_GET['path']) ? $_GET['path'] : '';
$pathParts = explode('/', rtrim($path, '/'));

$resource = $pathParts[0] ?? null;
$id = $pathParts[1] ?? null;

// Проверяем, что ресурс - 'events'
if ($resource !== 'events') {
    http_response_code(404);
    echo json_encode(['message' => 'Endpoint not found.']);
    exit();
}

// --- ОБРАБОТКА ЗАПРОСОВ ---
$database = new Database();
$db = $database->connect();
$data = json_decode(file_get_contents("php://input"), true);

switch ($method) {
    case 'GET':
        if ($id) {
            // Получить одно событие по ID
            $stmt = $db->prepare("SELECT id, title, date, location, description FROM events WHERE id = :id");
            $stmt->bindParam(':id', $id);
            $stmt->execute();
            $event = $stmt->fetch();
            if ($event) {
                echo json_encode($event);
            } else {
                http_response_code(404);
                echo json_encode(['message' => 'Event not found.']);
            }
        } else {
            // Получить все события
            $stmt = $db->prepare("SELECT id, title, date, location FROM events ORDER BY date DESC");
            $stmt->execute();
            $events = $stmt->fetchAll();
            echo json_encode($events);
        }
        break;

    case 'POST':
        // Создать новое событие
        if (empty($data['title']) || empty($data['date']) || empty($data['location'])) {
            http_response_code(400);
            echo json_encode(['message' => 'Missing required fields: title, date, location.']);
            break;
        }

        $query = "INSERT INTO events (title, date, location, description) VALUES (:title, :date, :location, :description)";
        $stmt = $db->prepare($query);

        // Очистка данных
        $title = htmlspecialchars(strip_tags($data['title']));
        $date = htmlspecialchars(strip_tags($data['date']));
        $location = htmlspecialchars(strip_tags($data['location']));
        $description = isset($data['description']) ? htmlspecialchars(strip_tags($data['description'])) : null;

        $stmt->bindParam(':title', $title);
        $stmt->bindParam(':date', $date);
        $stmt->bindParam(':location', $location);
        $stmt->bindParam(':description', $description);

        if ($stmt->execute()) {
            http_response_code(201);
            $lastId = $db->lastInsertId();
            echo json_encode(['id' => $lastId, 'message' => 'Event created.']);
        } else {
            http_response_code(500);
            echo json_encode(['message' => 'Failed to create event.']);
        }
        break;

    case 'PUT':
        // Обновить событие
        if (!$id) {
            http_response_code(400);
            echo json_encode(['message' => 'Event ID is required.']);
            break;
        }
        
        // Проверяем, что есть хоть одно поле для обновления
        if (empty($data['title']) && empty($data['date']) && empty($data['location']) && !isset($data['description'])) {
            http_response_code(400);
            echo json_encode(['message' => 'At least one field to update is required.']);
            break;
        }

        // Динамически строим запрос
        $query = "UPDATE events SET ";
        $params = [];
        $fields = ['title', 'date', 'location', 'description'];
        
        foreach($fields as $field) {
            if(isset($data[$field])) {
                $query .= "$field = :$field, ";
                $params[$field] = htmlspecialchars(strip_tags($data[$field]));
            }
        }
        $query = rtrim($query, ', ') . " WHERE id = :id";
        $params['id'] = $id;
        
        $stmt = $db->prepare($query);

        if ($stmt->execute($params)) {
            if ($stmt->rowCount() > 0) {
                http_response_code(200);
                echo json_encode(['message' => 'Event updated.']);
            } else {
                http_response_code(404);
                echo json_encode(['message' => 'Event not found or data is the same.']);
            }
        } else {
            http_response_code(500);
            echo json_encode(['message' => 'Failed to update event.']);
        }
        break;

    case 'DELETE':
        // Удалить событие
        if (!$id) {
            http_response_code(400);
            echo json_encode(['message' => 'Event ID is required.']);
            break;
        }
        
        $query = "DELETE FROM events WHERE id = :id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':id', $id);

        if ($stmt->execute()) {
            if ($stmt->rowCount() > 0) {
                http_response_code(200);
                echo json_encode(['message' => 'Event deleted.']);
            } else {
                http_response_code(404);
                echo json_encode(['message' => 'Event not found.']);
            }
        } else {
            http_response_code(500);
            echo json_encode(['message' => 'Failed to delete event.']);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(['message' => 'Method Not Allowed']);
        break;
}