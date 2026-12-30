<?php
// Serves the API and the built React interface from one address.
date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Riyadh');
ini_set('display_errors', '0');

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');

if (!str_starts_with($path, '/api/')) {
    serveInterface($path);
    return;
}

require __DIR__ . '/../src/ValidationError.php';
require __DIR__ . '/../src/Invoices.php';
require __DIR__ . '/../src/Spreadsheet.php';

try {
    if ($path === '/api/invoices/export' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        sendExport();
        return;
    }
    [$code, $body] = handle($path);
} catch (ValidationError $e) {
    [$code, $body] = [422, ['message' => 'Check the marked fields.', 'errors' => $e->errors]];
} catch (Throwable $e) {
    error_log((string) $e);
    [$code, $body] = [500, ['message' => 'Something went wrong on the server.']];
}

http_response_code($code);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

function handle(string $path): array
{
    $method = $_SERVER['REQUEST_METHOD'];

    if ($path === '/api/invoices' && $method === 'GET') {
        return [200, invoices()->list(query('q'), query('status') ?: 'all', (int) query('page') ?: 1)];
    }
    if ($path === '/api/invoices' && $method === 'POST') {
        $input = jsonBody();
        return $input === null ? [400, ['message' => 'Send the invoice as JSON.']] : [201, invoices()->create($input)];
    }
    if (preg_match('~^/api/invoices/(\d{1,15})$~D', $path, $match) && $method === 'PUT') {
        $input = jsonBody();
        if ($input === null) {
            return [400, ['message' => 'Send the invoice as JSON.']];
        }
        $invoice = invoices()->update((int) $match[1], $input);
        return $invoice ? [200, $invoice] : [404, ['message' => 'This invoice does not exist.']];
    }
    return [404, ['message' => 'Not found.']];
}

function query(string $key): string
{
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
}

function sendExport(): void
{
    $labels = ['paid' => 'Paid', 'unpaid' => 'Not due yet', 'overdue' => 'Overdue'];
    $rows = array_map(fn (array $row) => [
        $row['number'],
        $row['customer'],
        $row['email'],
        new DateTimeImmutable($row['issued']),
        new DateTimeImmutable($row['due']),
        $row['amount_cents'] / 100 + 0.0,
        $labels[$row['status']],
    ], invoices()->export(query('q'), query('status') ?: 'all'));

    $file = Spreadsheet::build('Invoices', ['Number', 'Customer', 'Email', 'Issued', 'Due', 'Amount', 'Status'], $rows);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="invoices-' . date('Y-m-d') . '.xlsx"');
    header('Content-Length: ' . strlen($file));
    header('Cache-Control: no-store');
    echo $file;
}

function invoices(): Invoices
{
    $data = __DIR__ . '/../data';
    $file = getenv('APP_DB') ?: "$data/invoices.sqlite";
    $isNew = !file_exists($file);
    $invoices = new Invoices(new PDO("sqlite:$file"), date('Y-m-d'));
    if ($isNew) {
        $invoices->importCsv("$data/invoices.csv");
    }
    return $invoices;
}

/** JSON only: a form on another website cannot send this content type without permission. */
function jsonBody(): ?array
{
    if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
        return null;
    }
    $body = json_decode(file_get_contents('php://input'), true);
    return is_array($body) ? $body : null;
}

function serveInterface(string $path): void
{
    $types = ['html' => 'text/html; charset=utf-8', 'js' => 'text/javascript', 'css' => 'text/css', 'svg' => 'image/svg+xml'];
    $root = realpath(__DIR__ . '/../../frontend/dist');
    if (!$root) {
        http_response_code(503);
        echo 'The interface is not built yet. Run: npm run build';
        return;
    }
    $file = realpath($root . $path);
    if (!$file || !is_file($file) || !str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
        $file = "$root/index.html";
    }
    header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    header('X-Content-Type-Options: nosniff');
    readfile($file);
}
