<?php
require __DIR__ . '/../src/ValidationError.php';
require __DIR__ . '/../src/Invoices.php';
require __DIR__ . '/../src/Spreadsheet.php';

$passed = 0;
$failed = 0;

function check(string $name, bool $ok): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $name . PHP_EOL;
}

function errorsFor(callable $action): array
{
    try {
        $action();
        return [];
    } catch (ValidationError $e) {
        return array_keys($e->errors);
    }
}

function invoice(array $changes = []): array
{
    return $changes + [
        'customer' => 'Test Co', 'email' => 'a@test.example', 'issued' => '2026-12-01',
        'due' => '2026-12-20', 'amount_cents' => 1050, 'status' => 'unpaid',
    ];
}

$db = new Invoices(new PDO('sqlite::memory:'), '2026-12-15');

$first = $db->create(invoice());
check('first invoice gets a number', $first['number'] === 1001);
check('next invoice gets the next number', $db->create(invoice(['due' => '2026-12-14']))['number'] === 1002);
$db->create(invoice(['due' => '2026-12-15', 'customer' => '100% Wool']));
$db->create(invoice(['status' => 'paid', 'due' => '2026-12-02']));

check('due yesterday is overdue', $db->list('', 'overdue')['total'] === 1);
check('due today is not overdue', $db->list('', 'unpaid')['total'] === 2);
check('paid is never overdue', $db->list('', 'paid')['items'][0]['status'] === 'paid');
check('outstanding counts unpaid only', $db->list()['summary']['outstanding_cents'] === 3150);
check('overdue total', $db->list()['summary']['overdue_cents'] === 1050);
check('newest first', $db->list()['items'][0]['number'] === 1004);

check('search by name', $db->list('wool')['total'] === 1);
check('search by number', $db->list('1002')['total'] === 1);
check('percent sign is plain text', $db->list('%')['total'] === 1);
check('SQL in the search is plain text', $db->list("' OR 1=1 --")['total'] === 0);

$changed = $db->update($first['id'], invoice(['customer' => 'New Name', 'status' => 'paid']));
check('update changes the invoice', $changed['customer'] === 'New Name' && $changed['status'] === 'paid');
check('update keeps the number', $changed['number'] === 1001);
check('updating a missing invoice returns null', $db->update(999, invoice()) === null);

check('empty input reports every field', errorsFor(fn () => $db->create([])) === ['customer', 'email', 'issued', 'due', 'amount', 'status']);
check('due before issue is rejected', errorsFor(fn () => $db->create(invoice(['due' => '2026-11-30']))) === ['due']);
check('impossible date is rejected', errorsFor(fn () => $db->create(invoice(['issued' => '2026-02-30']))) === ['issued']);
check('zero amount is rejected', errorsFor(fn () => $db->create(invoice(['amount_cents' => 0]))) === ['amount']);
check('rejected invoices are not saved', $db->list()['total'] === 4);

$csv = new Invoices(new PDO('sqlite::memory:'), '2026-12-29');
$csv->importCsv(__DIR__ . '/../data/invoices.csv');
$page = $csv->list();
check('CSV import reads all rows', $page['total'] === 48 && $page['pages'] === 5);
check('CSV total matches', $page['summary']['outstanding_cents'] === 6489933);
check('last page has the rest', count($csv->list('', 'all', 5)['items']) === 8);
check('page out of range goes to the last page', $csv->list('', 'all', 99)['page'] === 5);

check('export has every page', count($csv->export()) === 48);
check('export follows the search', count($csv->export('Harbor')) === 6);
check('export follows the status', count($csv->export('', 'paid')) === $csv->list('', 'paid')['total']);

$file = Spreadsheet::build('Test', ['A', 'B', 'C'], [['=1+1 & <b>', 1250.5, new DateTimeImmutable('2026-12-29')]]);
check('Excel file is a ZIP', str_starts_with($file, "PK\x03\x04"));
check('Excel text is escaped and stays text', str_contains($file, 't="inlineStr"><is><t xml:space="preserve">=1+1 &amp; &lt;b&gt;</t>'));
check('Excel amount is a number', str_contains($file, '<v>1250.50</v>'));
check('Excel date is a real date', str_contains($file, '<v>46385</v>'));

echo PHP_EOL . "$passed passed, $failed failed" . PHP_EOL;
exit($failed ? 1 : 0);
