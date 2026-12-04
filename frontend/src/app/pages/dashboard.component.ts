import { CurrencyPipe, DatePipe, NgClass } from '@angular/common';
import { Component, DestroyRef, OnInit, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { OidcSecurityService } from 'angular-auth-oidc-client';
import { finalize, forkJoin } from 'rxjs';
import { LedgerUseCases } from '../ledger/application/ledger.use-cases';
import { decimalToCents, formatBrlCents } from '../ledger/domain/money';
import { DailyBalance, EntryType, LedgerEntry } from '../ledger/ledger.models';

@Component({
  selector: 'app-dashboard',
  standalone: true,
  imports: [ReactiveFormsModule, CurrencyPipe, DatePipe, NgClass],
  template: `
    <div class="app-shell">
      <aside class="sidebar">
        <a class="brand" href="#" aria-label="Fluxo, início"><span class="brand-mark"><i></i><i></i><i></i></span><span>fluxo<span class="brand-dot">.</span></span></a>
        <div class="workspace"><div class="workspace-icon">F</div><div class="workspace-copy"><strong>Conta principal</strong><small>Fluxo de caixa</small></div><span class="chevron">⌄</span></div>
        <div class="nav-label">MENU PRINCIPAL</div>
        <nav aria-label="Navegação principal">
          <button class="nav-item" [class.active]="activeMenu() === 'overview'" [attr.aria-current]="activeMenu() === 'overview' ? 'page' : null" type="button" (click)="selectMenu('overview')"><span class="nav-icon">▦</span>Visão geral</button>
          <button class="nav-item" [class.active]="activeMenu() === 'entries'" [attr.aria-current]="activeMenu() === 'entries' ? 'page' : null" type="button" (click)="selectMenu('entries')"><span class="nav-icon">⇄</span>Lançamentos</button>
          <button class="nav-item" [class.active]="activeMenu() === 'balances'" [attr.aria-current]="activeMenu() === 'balances' ? 'page' : null" type="button" (click)="selectMenu('balances')"><span class="nav-icon">▤</span>Consolidado diário</button>
        </nav>
        <div class="sidebar-bottom"><div class="help-card"><span class="help-icon">?</span><strong>Precisa de ajuda?</strong><p>Estamos aqui para ajudar você.</p><button type="button">Acessar suporte <span>↗</span></button></div><button class="profile" type="button" (click)="signIn()"><span class="avatar">FC</span><span class="profile-info"><strong>Minha conta</strong><small>{{ authenticated() ? 'Conta conectada' : 'Entrar na conta' }}</small></span><span class="profile-menu">···</span></button></div>
      </aside>

      <main class="main-content" id="visao-geral">
        <header class="topbar"><div class="breadcrumb">Páginas <span>/</span> <strong>Visão geral</strong></div><div class="top-actions"><button class="icon-button" aria-label="Notificações">♧<b></b></button><span class="top-divider"></span><span class="top-date">{{ today | date:'EEEE, d MMMM':'':'pt-BR' }}</span></div></header>
        <div class="page-wrap">
          <section class="welcome-row"><div><div class="eyebrow">{{ today | date:'EEEE, d MMMM, y':'':'pt-BR' }}</div><h1>Bom dia <span>✦</span></h1><p>Acompanhe o movimento do seu negócio hoje.</p></div><button class="button button-primary" type="button" (click)="openForm()" [disabled]="!authenticated()"><span>＋</span> Novo lançamento</button></section>

          @if (!authenticated()) { <div class="notice" role="status"><span class="notice-check">↗</span><div><strong>Conecte sua conta para consultar seus dados</strong><small>Entre pelo provedor de identidade configurado para acessar lançamentos e consolidados.</small></div><button class="button button-primary" type="button" (click)="signIn()">Entrar</button></div> }

          @if (notice()) { <div class="notice" role="status"><span class="notice-check">✓</span><div><strong>Lançamento registrado com sucesso</strong><small>O saldo consolidado pode levar alguns instantes para refletir essa movimentação.</small></div><button type="button" aria-label="Fechar aviso" (click)="notice.set('')">×</button></div> }
          @if (error()) { <div class="error-banner" role="alert"><span>!</span>{{ error() }}<button type="button" (click)="loadData()">Tentar novamente</button></div> }

          @if (activeMenu() === 'overview') { <section class="summary-grid" aria-label="Resumo financeiro">
            <article class="summary-card balance-card"><div class="card-heading"><span>Saldo do período</span><span class="card-symbol">↗</span></div><div class="big-amount">{{ balanceTotal() }}</div><div class="card-foot"><span class="status-dot"></span>{{ balanceStatus() }} <span class="updated">{{ updatedAt() }}</span></div></article>
            <article class="summary-card"><div class="card-heading"><span>Entradas</span><span class="metric-icon green">↓</span></div><div class="metric-value">{{ credits() }}</div><div class="metric-sub"><span>no período selecionado</span></div></article>
            <article class="summary-card"><div class="card-heading"><span>Saídas</span><span class="metric-icon red">↑</span></div><div class="metric-value">{{ debits() }}</div><div class="metric-sub"><span>no período selecionado</span></div></article>
            <article class="summary-card"><div class="card-heading"><span>Lançamentos</span><span class="metric-icon purple">⇄</span></div><div class="metric-value">{{ entryCount() }}<small> lançamentos</small></div><div class="metric-sub"><span>no período selecionado</span></div><div class="entry-progress"><span></span></div><div class="progress-legend"><span><i class="legend-green"></i>{{ entryCredits() }} entradas</span><span><i class="legend-red"></i>{{ entryDebits() }} saídas</span></div></article>
          </section> }

          @if (activeMenu() !== 'entries') { <section class="middle-grid">
          <article class="panel chart-panel" id="consolidado"><div class="panel-header"><div><h2>Consolidado diário</h2><p>Entradas, saídas e saldo líquido por data</p></div><label class="select-wrap"><span class="sr-only">Período do consolidado</span><select aria-label="Selecionar período" (change)="changePeriod($event)"><option value="7">Últimos 7 dias</option><option value="30" selected>Últimos 30 dias</option></select><span>⌄</span></label></div><div class="chart-legend"><span><i class="legend-green"></i>Entradas</span><span><i class="legend-red"></i>Saídas</span></div>@if (balances().length === 0) { <div class="chart-empty">Os dados do consolidado diário aparecerão aqui após a primeira atualização.</div> } @else { <div class="balance-list">@for (balance of balances().slice(0, 7); track balance.business_date) {<div class="balance-row"><time>{{ businessDateLabel(balance.business_date) }}</time><span class="balance-track"><i class="bar-credit" [style.width.%]="barWidth(balance.credits)"></i><i class="bar-debit" [style.width.%]="barWidth(balance.debits)"></i></span><strong>{{ formatMoney(balance.net_balance) }}</strong><small [class.pending-text]="balance.status === 'pending'">{{ balance.status === 'pending' ? 'Pendente' : 'Atualizado' }}</small></div>}</div> }</article>
            <article class="panel breakdown-panel"><div class="panel-header"><div><h2>Resumo do período</h2><p>Visão geral das movimentações</p></div><span class="period-tag">{{ periodDays() === 7 ? 'Últimos 7 dias' : 'Últimos 30 dias' }}</span></div><div class="chart-empty summary-empty">Valores recebidos da API para o período selecionado.</div><div class="breakdown-list"><div><span><i class="legend-green"></i>Entradas</span><strong>{{ credits() }}</strong></div><div><span><i class="legend-red"></i>Saídas</span><strong>{{ debits() }}</strong></div><div class="breakdown-total"><span>Saldo líquido</span><strong>{{ balanceTotal() }}</strong></div></div></article>
          </section> }

          @if (activeMenu() !== 'balances') { <section class="panel transactions-panel" id="lancamentos"><div class="transactions-heading"><div><h2>Lançamentos recentes</h2><p>Acompanhe as últimas movimentações da sua conta</p></div><div class="transaction-actions"><label class="search-box"><span>⌕</span><input aria-label="Buscar lançamento" placeholder="Buscar lançamento..." (input)="search($event)"></label><label class="filter-wrap"><span aria-hidden="true">☷</span><select class="filter-select" aria-label="Filtrar lançamentos por tipo" (change)="filterType($event)"><option value="">Todos os tipos</option><option value="credit">Entradas</option><option value="debit">Saídas</option></select></label><button class="link-button" type="button" (click)="page.set(page() + 1); loadData()">Ver todos <span>→</span></button></div></div>
            @if (loading()) { <div class="table-state" role="status">Carregando lançamentos…</div> }
            @else if (filteredEntries().length === 0) { <div class="empty-state"><span>⇄</span><strong>Nenhum lançamento por aqui</strong><p>Quando houver movimentações, elas aparecerão nesta lista.</p></div> }
            @else { <div class="table-scroll"><table><thead><tr><th>DESCRIÇÃO</th><th>DATA</th><th>TIPO</th><th>STATUS</th><th class="amount-col">VALOR</th><th aria-label="Ações"></th></tr></thead><tbody>@for (entry of filteredEntries(); track entry.id) {<tr><td><span class="transaction-icon" [ngClass]="entry.type">{{ entry.type === 'credit' ? '↓' : '↑' }}</span><span class="description-cell"><strong>{{ entry.description }}</strong><small>{{ entry.type === 'credit' ? 'Crédito' : 'Débito' }} · {{ entry.id.slice(0, 8) }}</small></span></td><td>{{ businessDateLabel(entry.business_date) }}</td><td><span class="category-tag">{{ entry.type === 'credit' ? 'Crédito' : 'Débito' }}</span></td><td><span class="entry-status"><i></i>Confirmado</span></td><td class="amount-col" [class.amount-credit]="entry.type === 'credit'" [class.amount-debit]="entry.type === 'debit'">{{ entry.type === 'credit' ? '+' : '−' }}{{ entry.amount | currency:'BRL':'symbol':'1.2-2':'pt-BR' }}</td><td><button class="row-menu" type="button" aria-label="Mais opções">···</button></td></tr>}</tbody></table></div> }
            <div class="table-footer"><span>Exibindo {{ filteredEntries().length }} de {{ totalEntries() }} lançamentos</span><div><button type="button" [disabled]="page() <= 1" (click)="page.set(page() - 1); loadData()" aria-label="Página anterior">‹</button><span class="page-number">{{ page() }}</span><button type="button" (click)="page.set(page() + 1); loadData()" aria-label="Próxima página">›</button></div></div>
          </section> }
          <footer class="footer-note"><span>© 2026 Fluxo. Feito para simplificar sua gestão.</span><span>Seus dados financeiros são protegidos <span class="lock">♢</span></span></footer>
        </div>
      </main>
    </div>

    @if (formOpen()) { <div class="modal-backdrop" (click)="closeForm()" (keydown.escape)="closeForm()"><section class="entry-modal" role="dialog" aria-modal="true" aria-labelledby="modal-title" (click)="$event.stopPropagation()"><button class="modal-close" type="button" aria-label="Fechar" (click)="closeForm()">×</button><div class="modal-icon">＋</div><h2 id="modal-title">Novo lançamento</h2><p>Registre uma entrada ou saída na sua conta.</p><form [formGroup]="entryForm" (ngSubmit)="submit()"><fieldset><legend>Tipo de movimentação</legend><div class="type-options"><label [class.selected]="entryForm.controls.type.value === 'credit'"><input type="radio" formControlName="type" value="credit"><span>↓</span> Entrada</label><label [class.selected]="entryForm.controls.type.value === 'debit'"><input type="radio" formControlName="type" value="debit"><span>↑</span> Saída</label></div></fieldset><label class="field-label" for="amount">Valor</label><div class="amount-input"><span>R$</span><input id="amount" formControlName="amount" inputmode="decimal" placeholder="0,00" required aria-describedby="amount-help"><small id="amount-help">Informe o valor com duas casas decimais.</small></div><label class="field-label" for="description">Descrição</label><input class="text-input" id="description" formControlName="description" maxlength="240" placeholder="Ex.: Venda balcão" required><div class="field-row"><div><label class="field-label" for="date">Data do lançamento</label><input class="text-input" id="date" type="date" formControlName="business_date" required></div><div><label class="field-label" for="currency">Moeda</label><select class="text-input" id="currency" disabled><option>BRL · Real brasileiro</option></select></div></div>@if (formError()) { <div class="form-error" role="alert">{{ formError() }}</div> }<div class="modal-actions"><button class="button button-secondary" type="button" (click)="closeForm()">Cancelar</button><button class="button button-primary" type="submit" [disabled]="saving()">{{ saving() ? 'Salvando…' : 'Salvar lançamento' }}</button></div><div class="modal-footnote">O consolidado diário pode levar alguns instantes para atualizar.</div></form></section></div> }
  `
})
export class DashboardComponent implements OnInit {
  readonly activeMenu = signal<'overview' | 'entries' | 'balances'>('overview');
  private readonly ledger = inject(LedgerUseCases);
  private readonly auth = inject(OidcSecurityService);
  private readonly fb = inject(FormBuilder);
  private readonly destroyRef = inject(DestroyRef);
  readonly today = new Date();
  readonly loading = signal(false);
  readonly saving = signal(false);
  readonly formOpen = signal(false);
  readonly formError = signal('');
  readonly error = signal('');
  readonly notice = signal('');
  readonly authenticated = signal(false);
  readonly entries = signal<LedgerEntry[]>([]);
  readonly balances = signal<DailyBalance[]>([]);
  readonly totalEntries = signal(0);
  readonly page = signal(1);
  readonly entryType = signal<EntryType | undefined>(undefined);
  readonly periodDays = signal(30);
  readonly query = signal('');
  private pendingSubmission: { fingerprint: string; key: string } | undefined;
  readonly entryForm = this.fb.nonNullable.group({
    type: ['credit' as EntryType, Validators.required], amount: ['', [Validators.required, Validators.pattern(/^(0\.(0[1-9]|[1-9][0-9])|[1-9][0-9]{0,11}[.,][0-9]{2})$/)]],
    business_date: [this.dateInput(), Validators.required], description: ['', [Validators.required, Validators.maxLength(240)]]
  });

  ngOnInit(): void {
    this.auth.isAuthenticated$.pipe(takeUntilDestroyed(this.destroyRef)).subscribe(({ isAuthenticated }) => { this.authenticated.set(isAuthenticated); if (isAuthenticated) this.loadData(); });
  }

  credits(): string { return formatBrlCents(this.ledger.sumCents(this.balances().map((item) => item.credits))); }
  debits(): string { return formatBrlCents(this.ledger.sumCents(this.balances().map((item) => item.debits))); }
  balanceTotal(): string { return formatBrlCents(this.ledger.sumCents(this.balances().map((item) => item.net_balance))); }
  formatMoney(value: string): string { return formatBrlCents(decimalToCents(value)); }
  entryCount(): number { return this.totalEntries(); }
  entryCredits(): number { return this.entries().filter((entry) => entry.type === 'credit').length; }
  entryDebits(): number { return this.entries().filter((entry) => entry.type === 'debit').length; }
  balanceStatus(): string { return this.balances().some((item) => item.status === 'pending') ? 'Consolidação pendente' : 'Atualizado'; }
  updatedAt(): string { const last = this.balances().map((item) => item.updated_at).filter((date): date is string => date !== null).sort().at(-1); return last ? `· Atualizado ${new Date(last).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}` : '· Aguardando consolidação'; }
  filteredEntries(): LedgerEntry[] { const query = this.query().toLocaleLowerCase('pt-BR'); return this.entries().filter((entry) => entry.description.toLocaleLowerCase('pt-BR').includes(query)); }
  barWidth(value: string): number { const max = Math.max(1, ...this.balances().flatMap((balance) => [decimalToCents(balance.credits), decimalToCents(balance.debits)])); return Math.max(2, Math.round((Math.abs(decimalToCents(value)) / max) * 100)); }
  businessDateLabel(value: string): string { const [year, month, day] = value.split('-').map(Number); return new Date(year, month - 1, day).toLocaleDateString('pt-BR', { day: '2-digit', month: 'short', year: 'numeric' }); }

  loadData(): void {
    this.loading.set(true); this.error.set('');
    const from = this.dateInput(this.periodDays() - 1); const to = this.dateInput();
    forkJoin({ entries: this.ledger.listEntries(from, to, this.page(), this.entryType()), balances: this.ledger.listBalances(from, to) }).pipe(finalize(() => this.loading.set(false))).subscribe({ next: ({ entries, balances }) => { this.entries.set(entries.data); this.totalEntries.set(entries.meta.total); this.balances.set(balances.data); }, error: (problem: Error) => this.error.set(problem.message) });
  }
  openForm(): void { this.formError.set(''); this.formOpen.set(true); }
  closeForm(): void { if (!this.saving()) this.formOpen.set(false); }
  signIn(): void { this.auth.authorize(); }
  search(event: Event): void { this.query.set((event.target as HTMLInputElement).value); }
  selectMenu(menu: 'overview' | 'entries' | 'balances'): void { this.activeMenu.set(menu); }
  filterType(event: Event): void { const value = (event.target as HTMLSelectElement).value; this.entryType.set(value === 'credit' || value === 'debit' ? value : undefined); this.page.set(1); this.loadData(); }
  changePeriod(event: Event): void { this.periodDays.set(Number((event.target as HTMLSelectElement).value)); this.page.set(1); this.loadData(); }

  submit(): void {
    this.entryForm.markAllAsTouched();
    if (this.entryForm.invalid) { this.formError.set('Confira o valor, a data e a descrição. O valor deve ter duas casas decimais.'); return; }
    const value = this.entryForm.getRawValue();
    const amount = value.amount.trim().replace(',', '.');
    if (!/^(0\.(0[1-9]|[1-9][0-9])|[1-9][0-9]{0,11}\.[0-9]{2})$/.test(amount)) { this.formError.set('Informe um valor válido, como 125,50.'); return; }
    const submission = { type: value.type, amount, currency: 'BRL' as const, business_date: value.business_date, description: value.description.trim() };
    const fingerprint = JSON.stringify(submission);
    if (this.pendingSubmission?.fingerprint !== fingerprint) this.pendingSubmission = { fingerprint, key: crypto.randomUUID() };
    this.saving.set(true); this.formError.set('');
    this.ledger.createEntry(submission, this.pendingSubmission.key).pipe(finalize(() => this.saving.set(false))).subscribe({
      next: () => { this.pendingSubmission = undefined; this.formOpen.set(false); this.notice.set('saved'); this.entryForm.reset({ type: 'credit', amount: '', business_date: this.dateInput(), description: '' }); this.loadData(); },
      error: (problem: Error) => this.formError.set(problem.message)
    });
  }

  private dateInput(daysAgo = 0): string { const date = new Date(); date.setDate(date.getDate() - daysAgo); return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, '0'), String(date.getDate()).padStart(2, '0')].join('-'); }
}
