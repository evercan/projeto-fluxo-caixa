import { HttpClient, HttpErrorResponse, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, catchError, throwError } from 'rxjs';
import { environment } from '../../environments/environment';
import { CreateEntryResult, DailyBalance, EntryType, LedgerEntry, Page } from './ledger.models';

@Injectable({ providedIn: 'root' })
export class LedgerApiService {
  private readonly http = inject(HttpClient);
  private readonly baseUrl = environment.apiBaseUrl;

  listEntries(from: string, to: string, page = 1, type?: EntryType): Observable<Page<LedgerEntry>> {
    let params = new HttpParams().set('from', from).set('to', to).set('page', page).set('per_page', 8);
    if (type) params = params.set('type', type);
    return this.http.get<Page<LedgerEntry>>(`${this.baseUrl}/entries`, { params }).pipe(catchError(this.mapError));
  }

  listBalances(from: string, to: string): Observable<Page<DailyBalance>> {
    const params = new HttpParams().set('from', from).set('to', to).set('per_page', 31);
    return this.http.get<Page<DailyBalance>>(`${this.baseUrl}/daily-balances`, { params }).pipe(catchError(this.mapError));
  }

  createEntry(input: { type: EntryType; amount: string; currency: 'BRL'; business_date: string; description: string }, key: string): Observable<CreateEntryResult> {
    return this.http.post<CreateEntryResult>(`${this.baseUrl}/entries`, input, {
      headers: { 'Idempotency-Key': key, 'X-Correlation-ID': crypto.randomUUID() }
    }).pipe(catchError(this.mapError));
  }

  private readonly mapError = (error: HttpErrorResponse) => {
    const messages: Record<number, string> = {
      0: 'Não foi possível conectar à API. Confira sua conexão e tente novamente.',
      401: 'Sua sessão expirou. Entre novamente para continuar.',
      403: 'Seu perfil não tem acesso a esta operação.',
      409: 'Esta tentativa conflitou com outro envio. Atualize os dados antes de tentar de novo.',
      422: 'Confira os campos informados e tente novamente.',
      429: 'Muitas tentativas em pouco tempo. Aguarde um instante e tente novamente.',
      503: 'O serviço está temporariamente indisponível. Tente novamente em alguns minutos.'
    };
    return throwError(() => new Error(messages[error.status] ?? 'Ocorreu um erro ao carregar os dados.'));
  };
}
