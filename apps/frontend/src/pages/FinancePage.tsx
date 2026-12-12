import { useMemo, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AppShell } from '../components/layout/AppShell'
import { PageHeader } from '../components/layout/PageHeader'
import { Alert } from '../components/ui/Alert'
import { AsyncSelect } from '../components/ui/AsyncSelect'
import { Badge } from '../components/ui/Badge'
import { Button } from '../components/ui/Button'
import { Card, CardContent, CardHeader, CardTitle } from '../components/ui/Card'
import { Input } from '../components/ui/Input'
import { Spinner } from '../components/ui/Spinner'
import { apiClient } from '../lib/api/client'
import { useAuth } from '../features/auth/useAuth'

function todayIsoDate() { return new Date().toISOString().slice(0, 10) }

export function FinancePage() {
  const qc = useQueryClient()
  const { hasPermission } = useAuth()
  const canManage = hasPermission('accounting.manage') || hasPermission('finance.manage')
  const canPost = hasPermission('accounting.post')
  const [acct, setAcct] = useState({ code: '', name: '', type: 'expense', is_active: true })
  const [transfer, setTransfer] = useState(() => ({ from_account_id: '', to_account_id: '', amount: '', transferred_at: todayIsoDate(), memo: '' }))
  const [cash, setCash] = useState({ name: '', account_id: '', opening_balance: '0' })
  const [bank, setBank] = useState({ name: '', bank_name: '', account_number: '', account_id: '', opening_balance: '0' })
  const [journal, setJournal] = useState(() => ({ entry_date: todayIsoDate(), memo: '' }))
  const [jLines, setJLines] = useState([{ account_id: '', debit: '0', credit: '0', description: '' }, { account_id: '', debit: '0', credit: '0', description: '' }])

  const accounts = useQuery<any>({ queryKey: ['accounts'], queryFn: () => apiClient.get<any>('/api/v1/accounts') })
  const journals = useQuery<any>({ queryKey: ['journal-entries'], queryFn: () => apiClient.get<any>('/api/v1/journal-entries') })
  const transfers = useQuery<any>({ queryKey: ['account-transfers'], queryFn: () => apiClient.get<any>('/api/v1/account-transfers') })
  const cashAcc = useQuery<any>({ queryKey: ['cash-accounts'], queryFn: () => apiClient.get<any>('/api/v1/cash-accounts') })
  const bankAcc = useQuery<any>({ queryKey: ['bank-accounts'], queryFn: () => apiClient.get<any>('/api/v1/bank-accounts') })
  const recons = useQuery<any>({ queryKey: ['bank-reconciliations'], queryFn: () => apiClient.get<any>('/api/v1/bank-reconciliations') })
  const [recon, setRecon] = useState({ bank_account_id: '', statement_date: todayIsoDate(), statement_ending_balance: '0', notes: '' })
  const [reconLine, setReconLine] = useState({ recon_id: '', line_date: todayIsoDate(), description: '', reference: '', amount: '0', cleared: true })
  const [selectedReconId, setSelectedReconId] = useState('')
  const [importFile, setImportFile] = useState<File | null>(null)
  const [matchLineId, setMatchLineId] = useState('')
  const [matchJournalLineId, setMatchJournalLineId] = useState('')

  const reconDetail = useQuery<any>({ queryKey: ['bank-reconciliation', selectedReconId], queryFn: () => apiClient.get<any>(`/api/v1/bank-reconciliations/${selectedReconId}`), enabled: !!selectedReconId })
  const candidates = useQuery<any>({ queryKey: ['bank-recon-candidates', selectedReconId], queryFn: () => apiClient.get<any>(`/api/v1/bank-reconciliations/${selectedReconId}/candidates`), enabled: !!selectedReconId })

  const createAcct = useMutation({ mutationFn: () => apiClient.post('/api/v1/accounts', acct), onSuccess: () => { qc.invalidateQueries({ queryKey: ['accounts'] }); setAcct({ code: '', name: '', type: 'expense', is_active: true }) } })
  const createTransfer = useMutation({ mutationFn: () => apiClient.post('/api/v1/account-transfers', { ...transfer, from_account_id: Number(transfer.from_account_id), to_account_id: Number(transfer.to_account_id), amount: Number(transfer.amount) }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['account-transfers'] }); qc.invalidateQueries({ queryKey: ['journal-entries'] }); setTransfer({ from_account_id: '', to_account_id: '', amount: '', transferred_at: todayIsoDate(), memo: '' }) } })
  const createCash = useMutation({ mutationFn: () => apiClient.post('/api/v1/cash-accounts', { ...cash, account_id: Number(cash.account_id), opening_balance: Number(cash.opening_balance || 0) }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['cash-accounts'] }); setCash({ name: '', account_id: '', opening_balance: '0' }) } })
  const createBank = useMutation({ mutationFn: () => apiClient.post('/api/v1/bank-accounts', { ...bank, account_id: Number(bank.account_id), opening_balance: Number(bank.opening_balance || 0) }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['bank-accounts'] }); setBank({ name: '', bank_name: '', account_number: '', account_id: '', opening_balance: '0' }) } })
  const createJournal = useMutation({
    mutationFn: () => apiClient.post('/api/v1/journal-entries', {
      entry_date: journal.entry_date,
      memo: journal.memo || undefined,
      lines: jLines.map(l => ({ account_id: Number(l.account_id), debit: Number(l.debit || 0), credit: Number(l.credit || 0), description: l.description || undefined })),
    }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['journal-entries'] }); setJournal({ entry_date: todayIsoDate(), memo: '' }); setJLines([{ account_id: '', debit: '0', credit: '0', description: '' }, { account_id: '', debit: '0', credit: '0', description: '' }]) },
  })
  const reverseJournal = useMutation({ mutationFn: (id: number) => apiClient.post(`/api/v1/journal-entries/${id}/reverse`, {}), onSuccess: () => qc.invalidateQueries({ queryKey: ['journal-entries'] }) })
  const createRecon = useMutation({
    mutationFn: () => apiClient.post('/api/v1/bank-reconciliations', { bank_account_id: Number(recon.bank_account_id), statement_date: recon.statement_date, statement_ending_balance: Number(recon.statement_ending_balance), notes: recon.notes || undefined }),
    onSuccess: (res: any) => { qc.invalidateQueries({ queryKey: ['bank-reconciliations'] }); setRecon({ ...recon, statement_ending_balance: '0', notes: '' }); if (res?.data?.id) setSelectedReconId(String(res.data.id)) },
  })
  const addReconLine = useMutation({
    mutationFn: () => apiClient.post(`/api/v1/bank-reconciliations/${reconLine.recon_id}/lines`, { line_date: reconLine.line_date, description: reconLine.description || undefined, reference: reconLine.reference || undefined, amount: Number(reconLine.amount), cleared: reconLine.cleared }),
    onSuccess: () => { qc.invalidateQueries({ queryKey: ['bank-reconciliations'] }); qc.invalidateQueries({ queryKey: ['bank-reconciliation'] }); setReconLine({ ...reconLine, description: '', reference: '', amount: '0' }) },
  })
  const importStatement = useMutation({
    mutationFn: async () => { if (!selectedReconId || !importFile) throw new Error('Select reconciliation and CSV file'); const fd = new FormData(); fd.append('file', importFile); return apiClient.post(`/api/v1/bank-reconciliations/${selectedReconId}/import`, fd) },
    onSuccess: () => { setImportFile(null); qc.invalidateQueries({ queryKey: ['bank-reconciliations'] }); qc.invalidateQueries({ queryKey: ['bank-reconciliation'] }) },
  })
  const matchLine = useMutation({
    mutationFn: () => apiClient.post(`/api/v1/bank-reconciliations/${selectedReconId}/lines/${matchLineId}/match`, { journal_line_id: Number(matchJournalLineId), cleared: true }),
    onSuccess: () => { setMatchJournalLineId(''); qc.invalidateQueries({ queryKey: ['bank-reconciliations'] }); qc.invalidateQueries({ queryKey: ['bank-reconciliation'] }); qc.invalidateQueries({ queryKey: ['bank-recon-candidates'] }) },
  })
  const unmatchLine = useMutation({ mutationFn: (lineId: number) => apiClient.post(`/api/v1/bank-reconciliations/${selectedReconId}/lines/${lineId}/unmatch`), onSuccess: () => { qc.invalidateQueries({ queryKey: ['bank-reconciliations'] }); qc.invalidateQueries({ queryKey: ['bank-reconciliation'] }); qc.invalidateQueries({ queryKey: ['bank-recon-candidates'] }) } })
  const ignoreLine = useMutation({ mutationFn: (lineId: number) => apiClient.patch(`/api/v1/bank-reconciliations/${selectedReconId}/lines/${lineId}`, { match_status: 'ignored', cleared: true }), onSuccess: () => { qc.invalidateQueries({ queryKey: ['bank-reconciliations'] }); qc.invalidateQueries({ queryKey: ['bank-reconciliation'] }) } })
  const finalizeRecon = useMutation({ mutationFn: (id: number) => apiClient.post(`/api/v1/bank-reconciliations/${id}/finalize`), onSuccess: () => { qc.invalidateQueries({ queryKey: ['bank-reconciliations'] }); qc.invalidateQueries({ queryKey: ['bank-reconciliation'] }) } })

  const acctRows: any[] = accounts.data?.data ?? []
  const jRows: any[] = journals.data?.data ?? []
  const tRows: any[] = transfers.data?.data ?? []
  const detail = reconDetail.data?.data
  const detailLines: any[] = detail?.lines ?? []
  const candidateRows: any[] = candidates.data?.data ?? []
  const selectedLine = useMemo(() => detailLines.find((l: any) => String(l.id) === String(matchLineId)), [detailLines, matchLineId])
  const suggestedCandidates = useMemo(() => {
    if (!selectedLine) return candidateRows.slice(0, 10)
    const amt = Number(selectedLine.amount)
    return [...candidateRows].sort((a: any, b: any) => {
      const da = Math.abs(Number(a.signed_amount) - amt)
      const db = Math.abs(Number(b.signed_amount) - amt)
      return da - db
    }).slice(0, 10)
  }, [candidateRows, selectedLine])

  return (
    <AppShell>
      <div className="space-y-6">
        <PageHeader eyebrow="Finance" title="Finance & accounting" description="Accounts, cash/bank accounts, transfers, and journal entries. Journal entries are immutable; reversals only." />
        <div className="grid gap-6 lg:grid-cols-2">
          <Card><CardHeader><CardTitle>Accounts</CardTitle></CardHeader><CardContent className="space-y-3">
            {canManage && <div className="grid gap-2 sm:grid-cols-2"><Input label="Code" value={acct.code} onChange={e => setAcct({ ...acct, code: e.target.value })} /><Input label="Name" value={acct.name} onChange={e => setAcct({ ...acct, name: e.target.value })} /><label className="block text-left space-y-1.5"><span className="block text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-muted">Type</span><select className="w-full rounded-lg border border-line bg-surface px-3.5 py-2.5 text-sm" value={acct.type} onChange={e => setAcct({ ...acct, type: e.target.value })}>{['asset','liability','equity','income','expense'].map(t => <option key={t} value={t}>{t}</option>)}</select></label><div className="flex items-end"><Button onClick={() => createAcct.mutate()} disabled={!acct.code || !acct.name} isLoading={createAcct.isPending}>Add account</Button></div></div>}
            {createAcct.error && <p className="text-xs text-danger">{(createAcct.error as Error).message}</p>}
            <div className="overflow-x-auto max-h-72"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Code</th><th className="px-2 py-2">Name</th><th className="px-2 py-2">Type</th></tr></thead><tbody>{acctRows.map((a: any) => <tr key={a.id} className="border-b border-line/60"><td className="px-2 py-2">{a.code}</td><td className="px-2 py-2">{a.name}{a.is_system ? <Badge variant="secondary" className="ml-1">system</Badge> : null}</td><td className="px-2 py-2">{a.type}</td></tr>)}</tbody></table></div>
          </CardContent></Card>

          <Card><CardHeader><CardTitle>Account transfer</CardTitle></CardHeader><CardContent className="space-y-3">
            {canManage && <div className="grid gap-2 sm:grid-cols-2"><AsyncSelect label="From account" value={transfer.from_account_id} onChange={v => setTransfer({ ...transfer, from_account_id: v })} endpoint="/api/v1/accounts" mapOption={(a: any) => ({ id: a.id, label: `${a.code} - ${a.name}` })} /><AsyncSelect label="To account" value={transfer.to_account_id} onChange={v => setTransfer({ ...transfer, to_account_id: v })} endpoint="/api/v1/accounts" mapOption={(a: any) => ({ id: a.id, label: `${a.code} - ${a.name}` })} /><Input label="Amount" type="number" value={transfer.amount} onChange={e => setTransfer({ ...transfer, amount: e.target.value })} /><Input label="Date" type="date" value={transfer.transferred_at} onChange={e => setTransfer({ ...transfer, transferred_at: e.target.value })} /><div className="sm:col-span-2"><Button onClick={() => createTransfer.mutate()} disabled={!transfer.from_account_id || !transfer.to_account_id || !transfer.amount} isLoading={createTransfer.isPending}>Create transfer</Button></div></div>}
            {createTransfer.error && <p className="text-xs text-danger">{(createTransfer.error as Error).message}</p>}
            <div className="overflow-x-auto max-h-72"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Date</th><th className="px-2 py-2">From</th><th className="px-2 py-2">To</th><th className="px-2 py-2">Amount</th></tr></thead><tbody>{tRows.map((t: any) => <tr key={t.id} className="border-b border-line/60"><td className="px-2 py-2">{t.transferred_at}</td><td className="px-2 py-2">{t.from_account?.name || t.from_account_id}</td><td className="px-2 py-2">{t.to_account?.name || t.to_account_id}</td><td className="px-2 py-2">{Number(t.amount).toFixed(2)}</td></tr>)}</tbody></table></div>
          </CardContent></Card>
        </div>

        <div className="grid gap-6 lg:grid-cols-2">
          <Card><CardHeader><CardTitle>Cash accounts</CardTitle></CardHeader><CardContent className="space-y-3">
            {canManage && <div className="grid gap-2 sm:grid-cols-3"><Input label="Name" value={cash.name} onChange={e => setCash({ ...cash, name: e.target.value })} /><AsyncSelect label="Ledger account" value={cash.account_id} onChange={v => setCash({ ...cash, account_id: v })} endpoint="/api/v1/accounts" mapOption={(a: any) => ({ id: a.id, label: `${a.code} - ${a.name}` })} /><div className="flex items-end"><Button onClick={() => createCash.mutate()} disabled={!cash.name || !cash.account_id} isLoading={createCash.isPending}>Add</Button></div></div>}
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">Account</th></tr></thead><tbody>{(cashAcc.data?.data ?? []).map((c: any) => <tr key={c.id} className="border-b border-line/60"><td className="px-2 py-2">{c.name}</td><td className="px-2 py-2">{c.account?.name || c.account_id}</td></tr>)}</tbody></table></div>
          </CardContent></Card>
          <Card><CardHeader><CardTitle>Bank accounts</CardTitle></CardHeader><CardContent className="space-y-3">
            {canManage && <div className="grid gap-2 sm:grid-cols-3"><Input label="Name" value={bank.name} onChange={e => setBank({ ...bank, name: e.target.value })} /><Input label="Bank" value={bank.bank_name} onChange={e => setBank({ ...bank, bank_name: e.target.value })} /><AsyncSelect label="Ledger account" value={bank.account_id} onChange={v => setBank({ ...bank, account_id: v })} endpoint="/api/v1/accounts" mapOption={(a: any) => ({ id: a.id, label: `${a.code} - ${a.name}` })} /><div className="sm:col-span-3"><Button onClick={() => createBank.mutate()} disabled={!bank.name || !bank.account_id} isLoading={createBank.isPending}>Add bank account</Button></div></div>}
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Name</th><th className="px-2 py-2">Bank</th><th className="px-2 py-2">Account</th></tr></thead><tbody>{(bankAcc.data?.data ?? []).map((b: any) => <tr key={b.id} className="border-b border-line/60"><td className="px-2 py-2">{b.name}</td><td className="px-2 py-2">{b.bank_name || '—'}</td><td className="px-2 py-2">{b.account?.name || b.account_id}</td></tr>)}</tbody></table></div>
          </CardContent></Card>
        </div>

        <Card><CardHeader><CardTitle>Bank statement reconciliation</CardTitle></CardHeader><CardContent className="space-y-3">
          <p className="text-xs text-muted">Conservative workflow: create reconciliation, import CSV statement lines (or add manually), match/ignore lines against posted bank-ledger journal lines, then finalize. Automatic matching is not enabled (no approved rule in PRD/BD).</p>
          {canManage && <div className="grid gap-2 sm:grid-cols-4"><AsyncSelect label="Bank account" value={recon.bank_account_id} onChange={v => setRecon({ ...recon, bank_account_id: v })} endpoint="/api/v1/bank-accounts" mapOption={(b: any) => ({ id: b.id, label: b.name, sublabel: b.bank_name })} /><Input label="Statement date" type="date" value={recon.statement_date} onChange={e => setRecon({ ...recon, statement_date: e.target.value })} /><Input label="Statement ending balance" type="number" value={recon.statement_ending_balance} onChange={e => setRecon({ ...recon, statement_ending_balance: e.target.value })} /><div className="flex items-end"><Button onClick={() => createRecon.mutate()} disabled={!recon.bank_account_id} isLoading={createRecon.isPending}>Create</Button></div></div>}
          {createRecon.error && <p className="text-xs text-danger">{(createRecon.error as Error).message}</p>}
          <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">ID</th><th className="px-2 py-2">Bank</th><th className="px-2 py-2">Date</th><th className="px-2 py-2">Statement</th><th className="px-2 py-2">Book</th><th className="px-2 py-2">Diff</th><th className="px-2 py-2">Unmatched</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
            {(recons.data?.data ?? []).map((r: any) => <tr key={r.id} className={`border-b border-line/60 ${String(selectedReconId)===String(r.id)?'bg-surface-muted/40':''}`}><td className="px-2 py-2"><button className="underline" onClick={() => { setSelectedReconId(String(r.id)); setReconLine({ ...reconLine, recon_id: String(r.id) }) }}>#{r.id}</button></td><td className="px-2 py-2">{r.bank_account?.name || r.bank_account_id}</td><td className="px-2 py-2">{String(r.statement_date).slice(0,10)}</td><td className="px-2 py-2">{Number(r.statement_ending_balance).toFixed(2)}</td><td className="px-2 py-2">{Number(r.book_balance).toFixed(2)}</td><td className="px-2 py-2">{Number(r.difference).toFixed(2)}</td><td className="px-2 py-2">{r.unmatched_count ?? '—'}</td><td className="px-2 py-2"><Badge variant={r.status === 'reconciled' ? 'success' : 'secondary'}>{r.status}</Badge></td><td className="px-2 py-2">{canManage && r.status !== 'reconciled' && <Button size="sm" variant="secondary" onClick={() => finalizeRecon.mutate(r.id)}>Finalize</Button>}</td></tr>)}
            {!(recons.data?.data ?? []).length && <tr><td className="px-2 py-3 text-muted" colSpan={9}>No reconciliations.</td></tr>}
          </tbody></table></div>
          {finalizeRecon.error && <p className="text-xs text-danger">{(finalizeRecon.error as Error).message}</p>}

          {canManage && <div className="grid gap-2 sm:grid-cols-5 border border-line rounded p-3"><AsyncSelect label="Reconciliation" value={reconLine.recon_id} onChange={v => { setReconLine({ ...reconLine, recon_id: v }); setSelectedReconId(v) }} endpoint="/api/v1/bank-reconciliations" mapOption={(r: any) => ({ id: r.id, label: `#${r.id} ${r.bank_account?.name || ''}`, sublabel: r.status })} /><Input label="Line date" type="date" value={reconLine.line_date} onChange={e => setReconLine({ ...reconLine, line_date: e.target.value })} /><Input label="Description" value={reconLine.description} onChange={e => setReconLine({ ...reconLine, description: e.target.value })} /><Input label="Amount (+/-)" type="number" value={reconLine.amount} onChange={e => setReconLine({ ...reconLine, amount: e.target.value })} /><div className="flex items-end"><Button size="sm" onClick={() => addReconLine.mutate()} disabled={!reconLine.recon_id} isLoading={addReconLine.isPending}>Add line</Button></div><label className="sm:col-span-5 flex items-center gap-2 text-xs"><input type="checkbox" checked={reconLine.cleared} onChange={e => setReconLine({ ...reconLine, cleared: e.target.checked })} /> Cleared (affects difference)</label>{addReconLine.error && <p className="sm:col-span-5 text-xs text-danger">{(addReconLine.error as Error).message}</p>}</div>}

          {selectedReconId && <div className="space-y-3 border border-line rounded p-3">
            <div className="flex flex-wrap items-center gap-2 justify-between"><p className="text-sm font-medium">Reconciliation #{selectedReconId} detail</p><div className="flex gap-2 items-center">{canManage && <><input type="file" accept=".csv,text/csv" onChange={e => setImportFile(e.target.files?.[0] || null)} className="text-xs" /><Button size="sm" variant="secondary" onClick={() => importStatement.mutate()} disabled={!importFile} isLoading={importStatement.isPending}>Import CSV</Button></>}</div></div>
            {importStatement.error && <p className="text-xs text-danger">{(importStatement.error as Error).message}</p>}
            {importStatement.data ? <p className="text-xs text-success">Imported {String((importStatement.data as any)?.data?.created ?? 0)} line(s), skipped {String((importStatement.data as any)?.data?.skipped ?? 0)}.</p> : null}
            {reconDetail.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
              <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Date</th><th className="px-2 py-2">Description</th><th className="px-2 py-2">Ref</th><th className="px-2 py-2">Amount</th><th className="px-2 py-2">Match</th><th className="px-2 py-2">Matched journal</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
                {detailLines.map((l: any) => <tr key={l.id} className="border-b border-line/60"><td className="px-2 py-2">{l.line_date ? String(l.line_date).slice(0,10) : '—'}</td><td className="px-2 py-2">{l.description || '—'}</td><td className="px-2 py-2">{l.reference || '—'}</td><td className="px-2 py-2">{Number(l.amount).toFixed(2)}</td><td className="px-2 py-2"><Badge variant={l.match_status === 'matched' ? 'success' : l.match_status === 'ignored' ? 'secondary' : 'destructive'}>{l.match_status || 'unmatched'}</Badge></td><td className="px-2 py-2">{l.matched_journal_line?.entry?.journal_no || l.matched_journal_line_id || '—'}</td><td className="px-2 py-2 space-x-1">{canManage && detail?.status !== 'reconciled' && <><Button size="sm" variant="secondary" onClick={() => setMatchLineId(String(l.id))}>Match</Button>{l.match_status !== 'matched' && <Button size="sm" variant="secondary" onClick={() => ignoreLine.mutate(l.id)}>Ignore</Button>}{l.match_status === 'matched' && <Button size="sm" variant="secondary" onClick={() => unmatchLine.mutate(l.id)}>Unmatch</Button>}</>}</td></tr>)}
                {!detailLines.length && <tr><td className="px-2 py-3 text-muted" colSpan={7}>No lines yet. Import a CSV or add manual lines.</td></tr>}
              </tbody></table></div>
            )}

            {canManage && detail?.status !== 'reconciled' && <div className="grid gap-2 sm:grid-cols-3 border border-line rounded p-3">
              <label className="block text-left space-y-1.5"><span className="block text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-muted">Statement line</span><select className="w-full rounded-lg border border-line bg-surface px-3.5 py-2.5 text-sm" value={matchLineId} onChange={e => setMatchLineId(e.target.value)}><option value="">Select line</option>{detailLines.filter((l:any)=>l.match_status!=='matched').map((l:any)=><option key={l.id} value={l.id}>#{l.id} {String(l.line_date||'').slice(0,10)} {Number(l.amount).toFixed(2)} {l.description||''}</option>)}</select></label>
              <label className="block text-left space-y-1.5"><span className="block text-[11px] font-semibold uppercase tracking-[0.09em] text-ink-muted">Suggested journal line (same bank ledger)</span><select className="w-full rounded-lg border border-line bg-surface px-3.5 py-2.5 text-sm" value={matchJournalLineId} onChange={e => setMatchJournalLineId(e.target.value)}><option value="">Select candidate</option>{suggestedCandidates.map((c:any)=><option key={c.journal_line_id} value={c.journal_line_id}>{c.entry_date} {c.journal_no} {Number(c.signed_amount).toFixed(2)} {c.description || c.memo || ''}</option>)}</select></label>
              <div className="flex items-end"><Button size="sm" onClick={() => matchLine.mutate()} disabled={!matchLineId || !matchJournalLineId} isLoading={matchLine.isPending}>Match selected</Button></div>
              {matchLine.error && <p className="sm:col-span-3 text-xs text-danger">{(matchLine.error as Error).message}</p>}
              <p className="sm:col-span-3 text-xs text-muted">Suggestions are deterministic (closest signed amount). No automatic matching is applied.</p>
            </div>}
          </div>}
        </CardContent></Card>

        {canPost && (
          <Card><CardHeader><CardTitle>Create manual journal</CardTitle></CardHeader><CardContent className="space-y-3">
            <div className="grid gap-2 sm:grid-cols-3"><Input label="Entry date" type="date" value={journal.entry_date} onChange={e => setJournal({ ...journal, entry_date: e.target.value })} /><div className="sm:col-span-2"><Input label="Memo" value={journal.memo} onChange={e => setJournal({ ...journal, memo: e.target.value })} /></div></div>
            <div className="space-y-2">
              {jLines.map((l, idx) => (
                <div key={idx} className="grid gap-2 sm:grid-cols-5 border border-line rounded p-2">
                  <div className="sm:col-span-2"><AsyncSelect label="Account" value={l.account_id} onChange={v => { const n=[...jLines]; n[idx]={...l,account_id:v}; setJLines(n) }} endpoint="/api/v1/accounts" mapOption={(a: any) => ({ id: a.id, label: `${a.code} - ${a.name}` })} /></div>
                  <Input label="Debit" type="number" value={l.debit} onChange={e => { const n=[...jLines]; n[idx]={...l,debit:e.target.value}; setJLines(n) }} />
                  <Input label="Credit" type="number" value={l.credit} onChange={e => { const n=[...jLines]; n[idx]={...l,credit:e.target.value}; setJLines(n) }} />
                  <div className="flex items-end"><Button size="sm" variant="secondary" onClick={() => setJLines(jLines.filter((_, i) => i !== idx))} disabled={jLines.length <= 2}>Remove</Button></div>
                </div>
              ))}
              <div className="flex gap-2"><Button size="sm" variant="secondary" onClick={() => setJLines([...jLines, { account_id: '', debit: '0', credit: '0', description: '' }])}>Add line</Button><Button size="sm" onClick={() => createJournal.mutate()} isLoading={createJournal.isPending} disabled={jLines.some(l => !l.account_id)}>Post journal</Button></div>
              {createJournal.error && <p className="text-xs text-danger">{(createJournal.error as Error).message}</p>}
            </div>
          </CardContent></Card>
        )}

        <Card><CardHeader><CardTitle>Journal entries</CardTitle></CardHeader><CardContent>
          {journals.error && <Alert variant="destructive" title="Failed to load">{(journals.error as Error).message}</Alert>}
          {journals.isLoading ? <div className="flex items-center gap-2 text-sm text-muted"><Spinner size="sm" /> Loading...</div> : (
            <div className="overflow-x-auto"><table className="min-w-full text-left text-xs"><thead><tr className="border-b border-line text-muted"><th className="px-2 py-2">Entry</th><th className="px-2 py-2">Date</th><th className="px-2 py-2">Memo</th><th className="px-2 py-2">Status</th><th className="px-2 py-2">Action</th></tr></thead><tbody>
              {jRows.map((j: any) => <tr key={j.id} className="border-b border-line/60"><td className="px-2 py-2">{j.entry_no || `#${j.id}`}</td><td className="px-2 py-2">{j.entry_date}</td><td className="px-2 py-2">{j.memo || '—'}</td><td className="px-2 py-2"><Badge variant={j.status === 'reversed' ? 'destructive' : 'success'}>{j.status}</Badge></td><td className="px-2 py-2">{canPost && j.status === 'posted' && <Button size="sm" variant="secondary" onClick={() => reverseJournal.mutate(j.id)}>Reverse</Button>}</td></tr>)}
              {!jRows.length && <tr><td className="px-2 py-3 text-muted" colSpan={5}>No journal entries found.</td></tr>}
            </tbody></table></div>
          )}
          {reverseJournal.error && <p className="mt-2 text-xs text-danger">{(reverseJournal.error as Error).message}</p>}
        </CardContent></Card>
      </div>
    </AppShell>
  )
}
