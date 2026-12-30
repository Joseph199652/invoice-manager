export class ApiError extends Error {
  constructor(message, fields = {}) {
    super(message);
    this.fields = fields;
  }
}

async function request(path, options) {
  let response;
  try {
    response = await fetch(path, options);
  } catch (error) {
    if (error.name === 'AbortError') throw error;
    throw new ApiError('The server cannot be reached. Check that it is running.');
  }
  const body = await response.json().catch(() => null);
  if (!response.ok || body === null) {
    throw new ApiError(body?.message ?? 'The server sent an unexpected answer.', body?.errors);
  }
  return body;
}

export function listInvoices({ search, status, page }, signal) {
  const query = new URLSearchParams({ q: search, status, page });
  return request(`/api/invoices?${query}`, { signal });
}

/** The Excel file holds every page of the current search and status. */
export function exportUrl({ search, status }) {
  return `/api/invoices/export?${new URLSearchParams({ q: search, status })}`;
}

export function saveInvoice(invoice) {
  return request(invoice.id ? `/api/invoices/${invoice.id}` : '/api/invoices', {
    method: invoice.id ? 'PUT' : 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(invoice),
  });
}
