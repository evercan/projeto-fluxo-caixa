import { Injectable, inject } from '@angular/core';
import { LedgerApiService } from '../ledger-api.service';
import { EntryType } from '../ledger.models';
import { sumDecimalCents } from '../domain/money';

@Injectable({ providedIn: 'root' })
export class LedgerUseCases {
  private readonly api = inject(LedgerApiService);

  listEntries(from: string, to: string, page: number, type?: EntryType): ReturnType<LedgerApiService['listEntries']> {
    return this.api.listEntries(from, to, page, type);
  }
  listBalances(from: string, to: string): ReturnType<LedgerApiService['listBalances']> {
    return this.api.listBalances(from, to);
  }
  createEntry(input: { type: EntryType; amount: string; currency: 'BRL'; business_date: string; description: string }, key: string): ReturnType<LedgerApiService['createEntry']> {
    return this.api.createEntry(input, key);
  }
  sumCents(values: string[]): number { return sumDecimalCents(values); }
}
