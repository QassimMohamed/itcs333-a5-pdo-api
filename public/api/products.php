<?php
declare(strict_types=1);

/**
 * ITCS333 A5 starter — implement the products CRUD API per README contract.
 * Use db() from src/db.php and PREPARED STATEMENTS for all queries.
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

// TODO: implement GET (list + ?id=), POST, PUT ?id=, DELETE ?id=
// Return the correct HTTP status codes and JSON per the contract.

// ---- helpers ----
$respond = function (int $status, $payload): void {
    http_response_code($status);
    echo json_encode($payload);
    exit;
};

$normalize = fn(array $r): array => [
    'id'    => (int) $r['id'],
    'name'  => (string) $r['name'],
    'price' => (float) $r['price'],
    'stock' => (int) $r['stock'],
];

$find = function (int $id) use ($pdo, $normalize): ?array {
    if ($id < 1) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row === false ? null : $normalize($row);
};

// Returns [clean values, field errors]
$validate = function () : array {
    $raw = file_get_contents('php://input');
    $body = ($raw !== false && trim($raw) !== '') ? json_decode($raw, true) : null;
    if (!is_array($body) || array_is_list($body)) {
        return [[], ['body' => 'must be a valid JSON object']];
    }

    $errors = [];
    $clean = [];

    // name: required, 1-100 chars
    if (!isset($body['name']) || !is_string($body['name'])) {
        $errors['name'] = 'required, string of 1-100 characters';
    } else {
        $name = trim($body['name']);
        $len = mb_strlen($name);
        if ($len < 1 || $len > 100) {
            $errors['name'] = 'must be 1-100 characters';
        } else {
            $clean['name'] = $name;
        }
    }

    // price: required, number >= 0
    if (!array_key_exists('price', $body)) {
        $errors['price'] = 'required, number >= 0';
    } else {
        $p = $body['price'];
        if (is_string($p) && is_numeric($p)) {
            $p = $p + 0;
        }
        if ((!is_int($p) && !is_float($p)) || !is_finite((float) $p) || $p < 0) {
            $errors['price'] = 'must be a number >= 0';
        } else {
            $clean['price'] = (float) $p;
        }
    }

    // stock: optional int >= 0 (default 0)
    if (!array_key_exists('stock', $body) || $body['stock'] === null) {
        $clean['stock'] = 0;
    } else {
        $s = $body['stock'];
        if (is_string($s) && preg_match('/^\d+$/', $s)) {
            $s = (int) $s;
        } elseif (is_float($s) && is_finite($s) && floor($s) === $s) {
            $s = (int) $s;
        }
        if (!is_int($s) || $s < 0) {
            $errors['stock'] = 'must be an integer >= 0';
        } else {
            $clean['stock'] = $s;
        }
    }

    return [$clean, $errors];
};

// ---- parse ?id= (null = absent, -1 = present but invalid -> 404) ----
$id = null;
if (isset($_GET['id'])) {
    $rawId = $_GET['id'];
    $id = (is_string($rawId) && preg_match('/^\d{1,18}$/', $rawId)) ? (int) $rawId : -1;
}

// ---- routing ----
try {
    switch ($method) {
        case 'GET':
            if ($id === null) {
                $rows = $pdo->query('SELECT id, name, price, stock FROM products ORDER BY id')->fetchAll();
                $respond(200, array_map($normalize, $rows));
            }
            $product = $find($id);
            if ($product === null) {
                $respond(404, ['error' => 'not found']);
            }
            $respond(200, $product);
            break;

        case 'POST':
            [$clean, $errors] = $validate();
            if ($errors) {
                $respond(422, ['error' => 'validation', 'fields' => $errors]);
            }
            $stmt = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)');
            $stmt->execute([
                ':name'  => $clean['name'],
                ':price' => $clean['price'],
                ':stock' => $clean['stock'],
            ]);
            $newId = (int) $pdo->lastInsertId();
            $respond(201, $find($newId) ?? (['id' => $newId] + $clean));
            break;

        case 'PUT':
            if ($id === null || $find($id) === null) {
                $respond(404, ['error' => 'not found']);
            }
            [$clean, $errors] = $validate();
            if ($errors) {
                $respond(422, ['error' => 'validation', 'fields' => $errors]);
            }
            $stmt = $pdo->prepare('UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id');
            $stmt->execute([
                ':name'  => $clean['name'],
                ':price' => $clean['price'],
                ':stock' => $clean['stock'],
                ':id'    => $id,
            ]);
            $respond(200, $find($id));
            break;

        case 'DELETE':
            if ($id === null || $find($id) === null) {
                $respond(404, ['error' => 'not found']);
            }
            $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $respond(200, ['deleted' => true]);
            break;

        default:
            header('Allow: GET, POST, PUT, DELETE');
            $respond(405, ['error' => 'method not allowed']);
    }
} catch (PDOException $e) {
    $respond(500, ['error' => 'database error']);
}

http_response_code(501);
echo json_encode(['error' => 'not implemented']);
