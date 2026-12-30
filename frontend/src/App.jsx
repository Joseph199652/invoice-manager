import { useEffect, useState } from 'react';
import { exportUrl, listInvoices, saveInvoice } from './api.js';
import { formatCents } from './money.js';
import InvoiceForm from './InvoiceForm.jsx';
import InvoiceTable from './InvoiceTable.jsx';

const FILTERS = [
  ['all', 'All'],
  ['overdue', 'Overdue'],
  ['unpaid', 'Not due yet'],
  ['paid', 'Paid'],
];

export default function App() {
  const [text, setText] = useState('');
  const [query, setQuery] = useState({ search: '', status: 'all', page: 1 });
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [reload, setReload] = useState(0);
  const [editing, setEditing] = useState(null);

  // Wait until typing stops before searching.
  useEffect(() => {
    const timer = setTimeout(() => {
      setQuery((old) => (old.search === text.trim() ? old : { ...old, search: text.trim(), page: 1 }));
    }, 300);
    return () => clearTimeout(timer);
  }, [text]);

  // A newer request cancels the older one, so a slow answer never replaces a newer one.
  useEffect(() => {
    const controller = new AbortController();
    listInvoices(query, controller.signal)
      .then((result) => {
        setData(result);
        setError('');
      })
      .catch((problem) => {
        if (problem.name !== 'AbortError') setError(problem.message);
      });
    return () => controller.abort();
  }, [query, reload]);

  const refresh = () => setReload((count) => count + 1);

  async function markPaid(invoice) {
    try {
      await saveInvoice({ ...invoice, status: 'paid' });
      refresh();
    } catch (problem) {
      setError(problem.message);
    }
  }

  return (
    <main>
      <header>
        <h1>Invoices</h1>
        <div className="buttons">
          {data?.total > 0 && <a className="button" href={exportUrl(query)}>Export to Excel</a>}
          <button className="primary" onClick={() => setEditing({})}>Add invoice</button>
        </div>
      </header>

      {error && (
        <p className="error" role="alert">
          {error} <button onClick={refresh}>Try again</button>
        </p>
      )}

      {data && (
        <>
          <dl className="totals">
            <div>
              <dt>Outstanding</dt>
              <dd>{formatCents(data.summary.outstanding_cents)}</dd>
            </div>
            <div>
              <dt>Overdue</dt>
              <dd className="overdue">{formatCents(data.summary.overdue_cents)}</dd>
            </div>
          </dl>

          <div className="tools">
            <input
              type="search"
              aria-label="Search by customer or number"
              placeholder="Customer or number"
              value={text}
              onChange={(event) => setText(event.target.value)}
            />
            <div className="filters" role="group" aria-label="Status">
              {FILTERS.map(([value, label]) => (
                <button
                  key={value}
                  aria-pressed={query.status === value}
                  onClick={() => setQuery({ ...query, status: value, page: 1 })}
                >
                  {label}
                </button>
              ))}
            </div>
          </div>

          <InvoiceTable items={data.items} onEdit={setEditing} onMarkPaid={markPaid} />

          <nav aria-label="Pages">
            <button disabled={data.page <= 1} onClick={() => setQuery({ ...query, page: data.page - 1 })}>Previous</button>
            <span>Page {data.page} of {data.pages}, {data.total} {data.total === 1 ? 'invoice' : 'invoices'}</span>
            <button disabled={data.page >= data.pages} onClick={() => setQuery({ ...query, page: data.page + 1 })}>Next</button>
          </nav>
        </>
      )}

      {!data && !error && <p>Loading invoices…</p>}

      {editing && (
        <InvoiceForm
          invoice={editing}
          onClose={() => setEditing(null)}
          onSaved={() => {
            setEditing(null);
            refresh();
          }}
        />
      )}
    </main>
  );
}
