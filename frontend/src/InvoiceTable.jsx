import { formatCents } from './money.js';

const LABELS = { paid: 'Paid', unpaid: 'Not due yet', overdue: 'Overdue' };

export default function InvoiceTable({ items, onEdit, onMarkPaid }) {
  if (items.length === 0) {
    return <p className="empty">No invoices match this search. Change the text or choose All.</p>;
  }

  return (
    <div className="table">
      <table>
        <thead>
          <tr>
            <th>Number</th>
            <th>Customer</th>
            <th>Due</th>
            <th className="amount">Amount</th>
            <th>Status</th>
            <th><span className="hidden">Actions</span></th>
          </tr>
        </thead>
        <tbody>
          {items.map((invoice) => (
            <tr key={invoice.id}>
              <td>{invoice.number}</td>
              <td>{invoice.customer}</td>
              <td>{invoice.due}</td>
              <td className="amount">{formatCents(invoice.amount_cents)}</td>
              <td className={invoice.status}>{LABELS[invoice.status]}</td>
              <td className="actions">
                {invoice.status !== 'paid' && (
                  <button aria-label={`Mark invoice ${invoice.number} as paid`} onClick={() => onMarkPaid(invoice)}>Mark as paid</button>
                )}
                <button aria-label={`Edit invoice ${invoice.number}`} onClick={() => onEdit(invoice)}>Edit</button>
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
