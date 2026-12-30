# Invoice Manager

Demo project: a React interface on top of a PHP API, with SQLite. Built with Claude as an AI coding assistant and covered by automated tests. All customers and invoices are fictional.

- Search, filter by status and paging
- Add and edit invoices, mark them as paid
- Export the current search to Excel
- Input is checked in the form and again on the server

## Structure

- `backend/` PHP 8.2 API, no packages. `src/Invoices.php` holds the rules, `public/index.php` the routes.
- `frontend/` React with Vite.

## Run

    cd frontend
    npm install
    npm run build
    cd ..
    php -S 127.0.0.1:8098 backend/public/index.php

Open http://127.0.0.1:8098. PHP serves the built interface and the API from one address. The database is created from `backend/data/invoices.csv` on the first run.

## Test

    php backend/tests/run.php
    npm test --prefix frontend

## API

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/invoices?q=&status=&page=` | List, with totals |
| GET | `/api/invoices/export?q=&status=` | Excel file with every matching invoice |
| POST | `/api/invoices` | Add |
| PUT | `/api/invoices/{id}` | Edit |

Amounts are whole cents, so totals never pick up rounding errors.

## Before going live

There is no login. Add access control before the app is reachable from the internet.
