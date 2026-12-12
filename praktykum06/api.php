<?php

header('Content-Type: application/json; charset=utf-8');

function sendResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function getRequestData(): array
{
    if (!empty($_POST)) {
        return $_POST;
    }

    $rawBody = file_get_contents('php://input');
    if ($rawBody !== false && trim($rawBody) !== '') {
        $decoded = json_decode($rawBody, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return [];
}

function listProducts(PDO $pdo): void
{
    $stmt = $pdo->query('SELECT id, name, price, sku, stock FROM products ORDER BY id ASC');
    $products = $stmt->fetchAll();

    sendResponse(200, [
        'success' => true,
        'data' => $products,
    ]);
}

function getProduct(PDO $pdo, mixed $rawId): void
{
    $id = filter_var($rawId, FILTER_VALIDATE_INT);
    if ($id === false || $id <= 0) {
        sendResponse(400, [
            'success' => false,
            'error' => 'Поле id має бути цілим додатним числом',
        ]);
    }

    $stmt = $pdo->prepare('SELECT id, name, price, sku, stock FROM products WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $product = $stmt->fetch();

    if (!$product) {
        sendResponse(404, [
            'success' => false,
            'error' => 'Товар із вказаним id не знайдено',
        ]);
    }

    sendResponse(200, [
        'success' => true,
        'data' => $product,
    ]);
}

function createProduct(PDO $pdo): void
{
    $data = getRequestData();

    $name = trim((string)($data['name'] ?? ''));
    $price = $data['price'] ?? null;
    $sku = trim((string)($data['sku'] ?? ''));
    $stock = $data['stock'] ?? null;

    if ($name === '') {
        sendResponse(400, [
            'success' => false,
            'error' => 'Поле name є обов\'язковим',
        ]);
    }

    if ($price === null || $price === '' || !is_numeric($price) || (float)$price <= 0) {
        sendResponse(400, [
            'success' => false,
            'error' => 'Поле price є обов\'язковим і має бути числом більшим за 0',
        ]);
    }

    if ($sku === '' || !preg_match('/^[A-Za-z]+-\d+$/', $sku)) {
        sendResponse(400, [
            'success' => false,
            'error' => 'Поле sku є обов\'язковим і має відповідати формату ABC-123',
        ]);
    }

    if ($stock === null || $stock === '' || filter_var($stock, FILTER_VALIDATE_INT) === false || (int)$stock < 0) {
        sendResponse(400, [
            'success' => false,
            'error' => 'Поле stock є обов\'язковим і має бути цілим невід\'ємним числом',
        ]);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO products (name, price, sku, stock) VALUES (:name, :price, :sku, :stock)'
    );
    $stmt->execute([
        ':name' => $name,
        ':price' => (float)$price,
        ':sku' => $sku,
        ':stock' => (int)$stock,
    ]);

    $newId = (int)$pdo->lastInsertId();

    $selectStmt = $pdo->prepare('SELECT id, name, price, sku, stock FROM products WHERE id = :id');
    $selectStmt->execute([':id' => $newId]);
    $createdProduct = $selectStmt->fetch();

    sendResponse(201, [
        'success' => true,
        'data' => $createdProduct,
    ]);
}

function restockProduct(PDO $pdo): void
{
    $data = getRequestData();

    $rawId = $_GET['id'] ?? ($data['id'] ?? null);
    $id = filter_var($rawId, FILTER_VALIDATE_INT);
    if ($id === false || $id <= 0) {
        sendResponse(400, [
            'success' => false,
            'error' => 'Поле id є обов\'язковим і має бути цілим додатним числом',
        ]);
    }

    $rawQuantity = $data['quantity'] ?? null;
    $quantity = filter_var($rawQuantity, FILTER_VALIDATE_INT);
    if ($quantity === false || $quantity <= 0) {
        sendResponse(400, [
            'success' => false,
            'error' => 'Поле quantity є обов\'язковим і має бути цілим числом більшим за 0',
        ]);
    }

    $checkStmt = $pdo->prepare('SELECT id FROM products WHERE id = :id');
    $checkStmt->execute([':id' => $id]);
    if (!$checkStmt->fetch()) {
        sendResponse(404, [
            'success' => false,
            'error' => 'Товар із вказаним id не знайдено',
        ]);
    }

    $updateStmt = $pdo->prepare('UPDATE products SET stock = stock + :quantity WHERE id = :id');
    $updateStmt->execute([
        ':quantity' => $quantity,
        ':id' => $id,
    ]);

    $selectStmt = $pdo->prepare('SELECT id, name, price, sku, stock FROM products WHERE id = :id');
    $selectStmt->execute([':id' => $id]);
    $updatedProduct = $selectStmt->fetch();

    sendResponse(200, [
        'success' => true,
        'data' => $updatedProduct,
    ]);
}

try {
    require_once __DIR__ . '/db.php';

    $method = $_SERVER['REQUEST_METHOD'];
    $resource = $_GET['resource'] ?? null;
    $id = $_GET['id'] ?? null;
    $action = $_GET['action'] ?? null;

    if ($resource !== 'products') {
        sendResponse(404, [
            'success' => false,
            'error' => 'Невідомий ресурс',
        ]);
    }

    if ($method === 'GET') {
        if ($id === null) {
            listProducts($pdo);
        } else {
            getProduct($pdo, $id);
        }
    } elseif ($method === 'POST') {
        if ($action === null) {
            createProduct($pdo);
        } elseif ($action === 'restock') {
            restockProduct($pdo);
        } else {
            sendResponse(400, [
                'success' => false,
                'error' => 'Невідоме значення параметра action',
            ]);
        }
    } else {
        sendResponse(405, [
            'success' => false,
            'error' => 'Метод не підтримується для цього ресурсу',
        ]);
    }
} catch (Throwable $e) {
    sendResponse(500, [
        'success' => false,
        'error' => 'Внутрішня помилка сервера',
    ]);
}