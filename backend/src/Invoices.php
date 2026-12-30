<?php

class Invoices
{
    public const PAGE_SIZE = 10;
    private const MAX_CENTS = 100_000_000_00;

    public function __construct(private PDO $db, private string $today)
    {
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $db->exec(
            "CREATE TABLE IF NOT EXISTS invoices (
                id INTEGER PRIMARY KEY,
                number INTEGER NOT NULL UNIQUE,
                customer TEXT NOT NULL,
                email TEXT NOT NULL,
                issued TEXT NOT NULL,
                due TEXT NOT NULL,
                amount_cents INTEGER NOT NULL,
                status TEXT NOT NULL CHECK (status IN ('paid', 'unpaid'))
            )"
        );
    }

    public function importCsv(string $file): void
    {
        $handle = fopen($file, 'r');
        $header = fgetcsv($handle, 0, ',', '"', '');
        $this->db->beginTransaction();
        $insert = $this->db->prepare(
            'INSERT INTO invoices (number, customer, email, issued, due, amount_cents, status) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        while (($line = fgetcsv($handle, 0, ',', '"', '')) !== false) {
            $row = array_combine($header, $line);
            $cents = (int) round((float) str_replace(',', '', $row['amount']) * 100);
            $insert->execute([$row['number'], $row['customer'], $row['email'], $row['issued'], $row['due'], $cents, $row['status']]);
        }
        $this->db->commit();
        fclose($handle);
    }

    /** One page of invoices, newest first, and totals for all invoices. */
    public function list(string $search = '', string $status = 'all', int $page = 1): array
    {
        [$filter, $values] = $this->filter($search, $status);

        $count = $this->db->prepare("SELECT COUNT(*) FROM invoices WHERE $filter");
        $count->execute($values);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min(max(1, $page), $pages);

        $rows = $this->db->prepare(
            "SELECT * FROM invoices WHERE $filter ORDER BY number DESC LIMIT " . self::PAGE_SIZE . ' OFFSET ' . ($page - 1) * self::PAGE_SIZE
        );
        $rows->execute($values);

        return [
            'items' => array_map($this->present(...), $rows->fetchAll()),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'summary' => $this->summary(),
        ];
    }

    /** All invoices that match, for the Excel file. */
    public function export(string $search = '', string $status = 'all'): array
    {
        [$filter, $values] = $this->filter($search, $status);
        $rows = $this->db->prepare("SELECT * FROM invoices WHERE $filter ORDER BY number DESC");
        $rows->execute($values);
        return array_map($this->present(...), $rows->fetchAll());
    }

    public function create(array $input): array
    {
        $data = $this->validate($input);
        $this->db->prepare(
            'INSERT INTO invoices (number, customer, email, issued, due, amount_cents, status)
             SELECT COALESCE(MAX(number), 1000) + 1, :customer, :email, :issued, :due, :amount_cents, :status FROM invoices'
        )->execute($data);
        return $this->find((int) $this->db->lastInsertId());
    }

    /** Returns null when the invoice does not exist. */
    public function update(int $id, array $input): ?array
    {
        if (!$this->find($id)) {
            return null;
        }
        $data = $this->validate($input);
        $this->db->prepare(
            'UPDATE invoices SET customer = :customer, email = :email, issued = :issued, due = :due,
             amount_cents = :amount_cents, status = :status WHERE id = :id'
        )->execute($data + ['id' => $id]);
        return $this->find($id);
    }

    /** @return array{string, array} SQL condition and its values */
    private function filter(string $search, string $status): array
    {
        $where = ['1 = 1'];
        $values = [];
        if ($search !== '') {
            $where[] = "(customer LIKE :q ESCAPE '\\' OR number LIKE :q ESCAPE '\\')";
            $values['q'] = '%' . addcslashes($search, '%_\\') . '%';
        }
        if ($status === 'paid') {
            $where[] = "status = 'paid'";
        } elseif ($status === 'overdue') {
            $where[] = "status = 'unpaid' AND due < :today";
            $values['today'] = $this->today;
        } elseif ($status === 'unpaid') {
            $where[] = "status = 'unpaid' AND due >= :today";
            $values['today'] = $this->today;
        }
        return [implode(' AND ', $where), $values];
    }

    private function find(int $id): ?array
    {
        $row = $this->db->prepare('SELECT * FROM invoices WHERE id = ?');
        $row->execute([$id]);
        $invoice = $row->fetch();
        return $invoice ? $this->present($invoice) : null;
    }

    private function present(array $row): array
    {
        if ($row['status'] === 'unpaid' && $row['due'] < $this->today) {
            $row['status'] = 'overdue';
        }
        return $row;
    }

    private function summary(): array
    {
        $query = $this->db->prepare(
            "SELECT COALESCE(SUM(amount_cents), 0) AS outstanding_cents,
                    COALESCE(SUM(CASE WHEN due < ? THEN amount_cents END), 0) AS overdue_cents
             FROM invoices WHERE status = 'unpaid'"
        );
        $query->execute([$this->today]);
        return $query->fetch();
    }

    private function validate(array $input): array
    {
        $text = fn (string $key) => is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        $errors = [];

        $customer = $text('customer');
        if ($customer === '' || strlen($customer) > 200) {
            $errors['customer'] = 'Enter the customer name.';
        }
        $email = $text('email');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        $issued = $text('issued');
        $due = $text('due');
        if (!self::isDate($issued)) {
            $errors['issued'] = 'Enter the issue date.';
        }
        if (!self::isDate($due)) {
            $errors['due'] = 'Enter the due date.';
        } elseif (!isset($errors['issued']) && $due < $issued) {
            $errors['due'] = 'The due date is before the issue date.';
        }
        $cents = $input['amount_cents'] ?? null;
        if (!is_int($cents) || $cents < 1 || $cents > self::MAX_CENTS) {
            $errors['amount'] = 'Enter an amount above zero.';
        }
        $status = $text('status');
        if (!in_array($status, ['paid', 'unpaid'], true)) {
            $errors['status'] = 'Choose paid or unpaid.';
        }

        if ($errors) {
            throw new ValidationError($errors);
        }
        return compact('customer', 'email', 'issued', 'due', 'status') + ['amount_cents' => $cents];
    }

    private static function isDate(string $text): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $text, $part) === 1
            && checkdate((int) $part[2], (int) $part[3], (int) $part[1]);
    }
}
