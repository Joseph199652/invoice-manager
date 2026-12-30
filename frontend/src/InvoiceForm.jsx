import { useEffect, useRef, useState } from 'react';
import { saveInvoice } from './api.js';
import { formatCents, parseCents } from './money.js';

export default function InvoiceForm({ invoice, onClose, onSaved }) {
  const dialog = useRef(null);
  const [values, setValues] = useState({
    customer: invoice.customer ?? '',
    email: invoice.email ?? '',
    issued: invoice.issued ?? '',
    due: invoice.due ?? '',
    amount: invoice.amount_cents ? formatCents(invoice.amount_cents) : '',
    status: invoice.status === 'paid' ? 'paid' : 'unpaid',
  });
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState('');
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    const element = dialog.current;
    element.showModal();
    return () => element.close();
  }, []);

  async function submit(event) {
    event.preventDefault();
    const { amount, ...rest } = values;
    setSaving(true);
    setMessage('');
    setErrors({});
    try {
      await saveInvoice({ ...rest, id: invoice.id, amount_cents: parseCents(amount) });
      onSaved();
    } catch (problem) {
      setErrors(problem.fields ?? {});
      setMessage(problem.message);
      setSaving(false);
    }
  }

  const field = (name, label, props) => (
    <label>
      {label}
      <input
        name={name}
        value={values[name]}
        aria-invalid={Boolean(errors[name])}
        onChange={(event) => setValues({ ...values, [name]: event.target.value })}
        {...props}
      />
      {errors[name] && <span className="field-error">{errors[name]}</span>}
    </label>
  );

  return (
    <dialog
      ref={dialog}
      aria-labelledby="form-title"
      onCancel={(event) => {
        event.preventDefault();
        onClose();
      }}
    >
      <form onSubmit={submit} noValidate>
        <h2 id="form-title">{invoice.id ? `Edit invoice ${invoice.number}` : 'Add invoice'}</h2>
        {field('customer', 'Customer', { autoComplete: 'off' })}
        {field('email', 'Email', { type: 'email', autoComplete: 'off' })}
        <div className="pair">
          {field('issued', 'Issue date', { type: 'date' })}
          {field('due', 'Due date', { type: 'date' })}
        </div>
        {field('amount', 'Amount', { inputMode: 'decimal' })}
        <label className="check">
          <input
            type="checkbox"
            checked={values.status === 'paid'}
            onChange={(event) => setValues({ ...values, status: event.target.checked ? 'paid' : 'unpaid' })}
          />
          Paid
        </label>
        {message && <p className="error" role="alert">{message}</p>}
        <div className="buttons">
          <button type="button" onClick={onClose}>Cancel</button>
          <button className="primary" disabled={saving}>{saving ? 'Saving…' : 'Save invoice'}</button>
        </div>
      </form>
    </dialog>
  );
}
