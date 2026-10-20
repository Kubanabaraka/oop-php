class PageUI {
  one(selector) { return document.querySelector(selector); }
  all(selector) { return [...document.querySelectorAll(selector)]; }
  notify(message) {
    this.one('.toast')?.remove();
    const element = document.createElement('div');
    element.className = 'toast text-xs';
    element.role = 'status';
    element.textContent = message;
    document.body.append(element);
    setTimeout(() => element.remove(), 4500);
  }
  start() {
    window.lucide?.createIcons();
    new AuthUI(this).bind();
    this.all('[data-close]').forEach(button => button.addEventListener('click', () => button.closest('dialog').close()));
    this.all('dialog').forEach(dialog => {
      dialog.setAttribute('aria-modal', 'true');
      dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const rect = dialog.getBoundingClientRect();
        if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
      });
    });
    const data = this.one('#customer-data');
    if (data) new CustomerDirectoryUI(this, JSON.parse(data.textContent)).bind();
  }
}

class AuthUI {
  constructor(page) { this.page = page; }
  bind() {
    const tabs = this.page.all('[data-tab]');
    tabs.forEach(button => {
      button.addEventListener('click', () => tabs.forEach(tab => {
        tab.setAttribute('aria-selected', tab === button);
        this.page.one('#' + tab.dataset.tab + '-panel').hidden = tab !== button;
      }));
      button.addEventListener('keydown', event => {
        if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
        event.preventDefault();
        const step = event.key === 'ArrowLeft' ? tabs.length - 1 : 1;
        const next = tabs[(tabs.indexOf(button) + step) % tabs.length];
        next.click(); next.focus();
      });
    });
    this.page.all('[data-password]').forEach(button => button.addEventListener('click', () => {
      const input = this.page.one('#' + button.dataset.password);
      input.type = input.type === 'password' ? 'text' : 'password';
      button.textContent = input.type === 'password' ? 'Show' : 'Hide';
      button.setAttribute('aria-pressed', input.type === 'text');
    }));
  }
}

class CustomerDirectoryUI {
  constructor(page, customers) {
    this.page = page;
    this.customers = customers;
    this.selected = null;
    this.filter = 'all';
    this.form = page.one('#customer-form');
  }
  one(selector) { return this.page.one(selector); }
  all(selector) { return this.page.all(selector); }
  find(id) { return this.customers.find(customer => String(customer.id) === String(id)); }
  bind() {
    this.one('#nid').addEventListener('input', () => {
      this.one('#nid').value = this.one('#nid').value.replace(/\D/g, '');
      this.countNid();
    });
    this.one('#new-customer').addEventListener('click', () => this.openForm(null));
    this.all('#customers-table tbody tr').forEach(row => row.addEventListener('click', event => {
      if (!event.target.closest('button,a,input,select')) this.openProfile(row.dataset.id);
    }));
    this.all('[data-view]').forEach(button => button.addEventListener('click', () => this.openProfile(button.dataset.view)));
    this.all('[data-edit]').forEach(button => button.addEventListener('click', () => this.openForm(this.find(button.dataset.edit))));
    this.one('#profile-edit')?.addEventListener('click', () => {
      this.one('#profile-dialog').close(); this.openForm(this.selected);
    });
    this.all('[data-delete]').forEach(button => button.addEventListener('click', () => {
      const customer = this.find(button.dataset.delete);
      this.one('#delete-id').value = customer.id;
      this.one('#delete-name').textContent = customer.name;
      this.one('#delete-dialog').showModal();
    }));
    this.all('[data-copy]').forEach(button => button.addEventListener('click', async () => {
      try { await navigator.clipboard.writeText(button.dataset.copy); this.page.notify('National ID copied.'); }
      catch { this.page.notify('Copy unavailable. Select the ID text to copy it.'); }
    }));
    ['#directory-search', '#global-search'].forEach(selector => this.one(selector)?.addEventListener('input', event => {
      ['#directory-search', '#global-search'].forEach(other => { if (this.one(other)) this.one(other).value = event.target.value; });
      this.applySearch(event.target.value);
    }));
    this.all('[data-filter]').forEach(button => button.addEventListener('click', () => {
      this.filter = button.dataset.filter;
      this.all('[data-filter]').forEach(tab => tab.setAttribute('aria-pressed', tab === button));
      this.applySearch(this.one('#directory-search').value);
    }));
    this.one('#notifications').addEventListener('click', () => this.page.notify('No new notifications. Document workflows arrive in a later phase.'));
    this.one('#export-pdf').addEventListener('click', () => window.print());
    this.one('#export-csv').addEventListener('click', () => this.exportCsv());
    this.one('#document-preview').addEventListener('change', event => this.previewFile(event.target.files[0]));
    const zone = this.one('#drop-zone');
    ['dragover', 'dragleave', 'drop'].forEach(type => zone.addEventListener(type, event => {
      event.preventDefault();
      zone.classList.toggle('!border-emerald-600', type === 'dragover');
      if (type === 'drop') this.previewFile(event.dataTransfer.files[0]);
    }));
  }
  countNid() {
    const length = this.one('#nid').value.length;
    this.one('#nid-count').textContent = length + '/16';
    this.one('#nid-count').style.color = length === 16 ? '#047857' : '#64748b';
  }
  openForm(customer) {
    this.form.reset();
    this.form.elements.action.value = customer ? 'update' : 'create';
    this.form.elements.id.value = customer?.id ?? '';
    this.one('#form-title').textContent = customer ? 'Edit customer' : 'Register customer';
    ['name', 'email', 'phone', 'nid', 'dob', 'physicalAddress'].forEach(key => this.form.elements[key].value = customer?.[key] ?? '');
    this.one('#file-label').textContent = '';
    this.countNid();
    this.one('#customer-dialog').showModal();
  }
  openProfile(id) {
    const customer = this.find(id);
    if (!customer) return;
    this.selected = customer;
    this.one('#profile-name').textContent = customer.name;
    this.one('#profile-id').textContent = 'CUS-' + customer.id;
    this.one('#profile-avatar').textContent = customer.name.split(' ').slice(0, 2).map(part => part[0]).join('');
    this.one('#profile-status').textContent = customer.kyc_status === 'verified' ? '✓ KYC verified by staff' : 'Pending document review';
    this.one('#profile-status').className = 'badge mt-5 ' + (customer.kyc_status === 'verified' ? '' : 'pending');
    const details = this.one('#profile-details'); details.replaceChildren();
    Object.entries({'National ID': customer.nid, 'Phone number': customer.phone, 'Email address': customer.email, 'Date of birth': customer.dob, 'Physical address': customer.physicalAddress}).forEach(([title, value]) => {
      const group = document.createElement('div');
      const term = document.createElement('dt'); term.className = 'text-xs muted mb-1'; term.textContent = title;
      const description = document.createElement('dd');
      description.className = 'font-semibold break-words ' + (['National ID', 'Phone number'].includes(title) ? 'mono' : '');
      description.textContent = value; group.append(term, description); details.append(group);
    });
    if (this.one('#kyc-id')) { this.one('#kyc-id').value = customer.id; this.one('#kyc_status').value = customer.kyc_status; }
    this.one('#profile-dialog').showModal();
  }
  applySearch(value) {
    const term = value.toLowerCase().trim(); let count = 0;
    this.all('#customers-table tbody tr').forEach(row => {
      row.hidden = !(row.dataset.search.includes(term) && (this.filter === 'all' || row.dataset.status === this.filter));
      if (!row.hidden) count++;
    });
    this.one('#empty-state').hidden = count !== 0;
    this.one('#result-count').textContent = count + ' of ' + this.customers.length + ' customers';
  }
  exportCsv() {
    const ids = new Set(this.all('#customers-table tbody tr').filter(row => !row.hidden).map(row => row.dataset.id));
    const keys = ['id', 'name', 'nid', 'phone', 'email', 'dob', 'physicalAddress', 'kyc_status'];
    const rows = [keys, ...this.customers.filter(customer => ids.has(String(customer.id))).map(customer => keys.map(key => customer[key]))];
    const csv = rows.map(row => row.map(value => {
      let cell = String(value ?? '');
      if (/^[\s]*[=+\-@\t\r\n]/.test(cell) || /^\d{16}$/.test(cell)) cell = "'" + cell;
      return '"' + cell.replace(/"/g, '""') + '"';
    }).join(',')).join('\r\n');
    const url = URL.createObjectURL(new Blob(['\uFEFF' + csv], {type: 'text/csv;charset=utf-8'}));
    const link = document.createElement('a'); link.href = url; link.download = 'mlms-customers.csv'; link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }
  previewFile(file) {
    if (!file) return;
    if (!['image/jpeg', 'image/png', 'application/pdf'].includes(file.type) || file.size > 5 * 1024 * 1024) {
      this.one('#document-preview').value = '';
      this.one('#file-label').textContent = 'Choose a PDF, JPG, or PNG smaller than 5 MB.';
      return;
    }
    this.one('#file-label').textContent = file.name + ' · selected locally, not uploaded';
  }
}

document.addEventListener('DOMContentLoaded', () => new PageUI().start());
