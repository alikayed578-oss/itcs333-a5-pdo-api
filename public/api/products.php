<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];



function send_json($data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function read_json_body(): ?array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    if (is_array($data)) {
        return $data;
    }
    return null;
}

function get_id(): ?int
{
    if (!isset($_GET['id']) || !is_string($_GET['id'])) {
        return null;
    }
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) {
        return null;
    }
    return $id;
}

function clean_product(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'price' => (float) $row['price'],
        'stock' => (int) $row['stock'],
    ];
}

function find_product(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    if ($row === false) {
        return null;
    }
    return clean_product($row);
}

// Returns [errors, values]. If errors is empty, the data is valid.
function validate_product(?array $data): array
{
    $errors = [];
    $values = ['name' => '', 'price' => 0.0, 'stock' => 0];

    if ($data === null) {
        $errors['body'] = 'invalid JSON';
        return [$errors, $values];
    }

    // name: required, string, 1-100 characters
    if (!isset($data['name']) || !is_string($data['name'])) {
        $errors['name'] = 'required';
    } else {
        $name = trim($data['name']);
        if (mb_strlen($name) < 1 || mb_strlen($name) > 100) {
            $errors['name'] = 'must be 1-100 characters';
        } else {
            $values['name'] = $name;
        }
    }

    // price: required, number >= 0
    if (!isset($data['price']) || is_bool($data['price']) || !is_numeric($data['price'])) {
        $errors['price'] = 'required, must be a number';
    } elseif ((float) $data['price'] < 0) {
        $errors['price'] = 'must be >= 0';
    } else {
        $values['price'] = (float) $data['price'];
    }

    // stock: optional, integer >= 0, default 0
    if (isset($data['stock'])) {
        $stock = is_bool($data['stock']) ? false : filter_var($data['stock'], FILTER_VALIDATE_INT);
        if ($stock === false || $stock < 0) {
            $errors['stock'] = 'must be an integer >= 0';
        } else {
            $values['stock'] = $stock;
        }
    }

    return [$errors, $values];
}



try {
    if ($method === 'GET') {
        if (isset($_GET['id'])) {
            $id = get_id();
            $product = ($id === null) ? null : find_product($pdo, $id);
            if ($product === null) {
                send_json(['error' => 'not found'], 404);
            }
            send_json($product, 200);
        }

        $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products ORDER BY id');
        $stmt->execute();
        $rows = array_map('clean_product', $stmt->fetchAll());
        send_json($rows, 200);
    }

    if ($method === 'POST') {
        [$errors, $values] = validate_product(read_json_body());
        if (count($errors) > 0) {
            send_json(['error' => 'validation', 'fields' => $errors], 422);
        }

        $stmt = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)');
        $stmt->execute([
            ':name' => $values['name'],
            ':price' => $values['price'],
            ':stock' => $values['stock'],
        ]);
        $newId = (int) $pdo->lastInsertId();
        send_json(find_product($pdo, $newId), 201);
    }

    if ($method === 'PUT') {
        $id = get_id();
        if ($id === null || find_product($pdo, $id) === null) {
            send_json(['error' => 'not found'], 404);
        }

        [$errors, $values] = validate_product(read_json_body());
        if (count($errors) > 0) {
            send_json(['error' => 'validation', 'fields' => $errors], 422);
        }

        $stmt = $pdo->prepare('UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id');
        $stmt->execute([
            ':name' => $values['name'],
            ':price' => $values['price'],
            ':stock' => $values['stock'],
            ':id' => $id,
        ]);
        send_json(find_product($pdo, $id), 200);
    }

    if ($method === 'DELETE') {
        $id = get_id();
        if ($id === null || find_product($pdo, $id) === null) {
            send_json(['error' => 'not found'], 404);
        }

        $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
        $stmt->execute([':id' => $id]);
        send_json(['deleted' => true], 200);
    }

    send_json(['error' => 'method not allowed'], 405);
} catch (PDOException $e) {
    send_json(['error' => 'server error'], 500);
};
