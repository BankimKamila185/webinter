import {
  AlertTriangle,
  CheckCircle2,
  ExternalLink,
  FileText,
  Globe,
  Loader2,
  Plus,
  Search,
  ShieldAlert,
  Sparkles,
  XCircle,
} from 'lucide-react';
import { type FormEvent, useCallback, useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { Navbar } from '../components/Navbar';
import { api, ensureCsrfCookie, extractApiError } from '../lib/api';
import type {
  Business,
  ExtractedFact,
  ResearchCandidate,
  Source,
  Website,
  WebsiteTheme,
} from '../types';

export function BusinessResearchPage() {
  const { id } = useParams<{ id: string }>();
  const navigate = useNavigate();

  const [business, setBusiness] = useState<Business | null>(null);
  const [sources, setSources] = useState<Source[]>([]);
  const [facts, setFacts] = useState<ExtractedFact[]>([]);
  const [candidates, setCandidates] = useState<ResearchCandidate[]>([]);
  const [conflicts, setConflicts] = useState<Record<string, ExtractedFact[]>>({});
  const [missingFields, setMissingFields] = useState<string[]>([]);

  const [loading, setLoading] = useState(true);
  const [researching, setResearching] = useState(false);
  const [generating, setGenerating] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const [theme, setTheme] = useState<WebsiteTheme>('modern');
  const [instructions, setInstructions] = useState('');

  // Manual fact form (for missing fields or blocked social profiles)
  const [newFactKey, setNewFactKey] = useState('hours');
  const [newFactValue, setNewFactValue] = useState('');

  const loadData = useCallback(async () => {
    if (!id) return;
    try {
      const [bizRes, factsRes] = await Promise.all([
        api.get<{ business: Business }>(`/businesses/${id}`),
        api.get<{
          facts: ExtractedFact[];
          conflicts: Record<string, ExtractedFact[]>;
          missing_fields: string[];
          candidates: ResearchCandidate[];
        }>(`/businesses/${id}/facts`),
      ]);
      setBusiness(bizRes.data.business);
      setSources(bizRes.data.business.sources ?? []);
      setFacts(factsRes.data.facts);
      setConflicts(factsRes.data.conflicts);
      setMissingFields(factsRes.data.missing_fields);
      setCandidates(factsRes.data.candidates);
    } catch (err) {
      setError(extractApiError(err, 'Could not load business research details.'));
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => {
    void loadData();
  }, [loadData]);

  const handleRunResearch = async () => {
    if (!id) return;
    setError(null);
    setNotice(null);
    setResearching(true);
    try {
      await ensureCsrfCookie();
      const { data } = await api.post<{
        sources: Source[];
        candidates: ResearchCandidate[];
        facts: ExtractedFact[];
        conflicts: Record<string, ExtractedFact[]>;
        missing_fields: string[];
      }>(`/businesses/${id}/research`);
      setSources(data.sources);
      setCandidates(data.candidates);
      setFacts(data.facts);
      setConflicts(data.conflicts);
      setMissingFields(data.missing_fields);
      setNotice('Research completed. Review any conflicts, blocked sources, or matches below.');
    } catch (err) {
      setError(extractApiError(err, 'Research run failed.'));
    } finally {
      setResearching(false);
    }
  };

  const handleCandidateAction = async (candidateId: number, action: 'select' | 'reject') => {
    if (!id) return;
    setError(null);
    try {
      await ensureCsrfCookie();
      const { data } = await api.post<{
        candidates: ResearchCandidate[];
        sources: Source[];
        facts: ExtractedFact[];
        conflicts: Record<string, ExtractedFact[]>;
        missing_fields: string[];
      }>(`/businesses/${id}/candidates/${candidateId}/select`, { action });
      setCandidates(data.candidates);
      setSources(data.sources);
      setFacts(data.facts);
      setConflicts(data.conflicts);
      setMissingFields(data.missing_fields);
    } catch (err) {
      setError(extractApiError(err, 'Could not update search match selection.'));
    }
  };

  const handleVerifyFact = async (factId: number) => {
    setError(null);
    try {
      await ensureCsrfCookie();
      const { data } = await api.put<{
        facts: ExtractedFact[];
        conflicts: Record<string, ExtractedFact[]>;
        missing_fields: string[];
      }>(`/facts/${factId}/verify`);
      setFacts(data.facts);
      setConflicts(data.conflicts);
      setMissingFields(data.missing_fields);
    } catch (err) {
      setError(extractApiError(err, 'Could not verify fact.'));
    }
  };

  const handleRejectFact = async (factId: number) => {
    setError(null);
    try {
      await ensureCsrfCookie();
      const { data } = await api.put<{
        facts: ExtractedFact[];
        conflicts: Record<string, ExtractedFact[]>;
        missing_fields: string[];
      }>(`/facts/${factId}/reject`);
      setFacts(data.facts);
      setConflicts(data.conflicts);
      setMissingFields(data.missing_fields);
    } catch (err) {
      setError(extractApiError(err, 'Could not reject fact.'));
    }
  };

  const handleAddManualFact = async (e: FormEvent) => {
    e.preventDefault();
    if (!id || !newFactValue.trim()) return;
    setError(null);
    try {
      await ensureCsrfCookie();
      const { data } = await api.post<{
        facts: ExtractedFact[];
        conflicts: Record<string, ExtractedFact[]>;
        missing_fields: string[];
      }>(`/businesses/${id}/facts`, {
        fact_key: newFactKey,
        fact_value: newFactValue.trim(),
      });
      setFacts(data.facts);
      setConflicts(data.conflicts);
      setMissingFields(data.missing_fields);
      setNewFactValue('');
      setNotice('Verified fact added.');
    } catch (err) {
      setError(extractApiError(err, 'Could not save manual fact.'));
    }
  };

  const handleGenerateWebsite = async () => {
    if (!id) return;
    setError(null);
    setGenerating(true);
    try {
      await ensureCsrfCookie();
      const { data } = await api.post<{ website: Website }>(`/businesses/${id}/generate`, {
        theme,
        instructions: instructions.trim() || null,
      });
      navigate(`/websites/${data.website.id}/edit`);
    } catch (err) {
      setError(extractApiError(err, 'Website generation failed.'));
    } finally {
      setGenerating(false);
    }
  };

  const conflictCount = Object.keys(conflicts).length;
  const pendingCandidates = candidates.filter((c) => c.selection_status === 'pending');

  if (loading) {
    return (
      <div className="min-h-screen bg-neutral-50">
        <Navbar />
        <div className="mx-auto flex max-w-5xl items-center gap-3 px-6 py-16 text-sm text-neutral-500">
          <Loader2 className="h-4 w-4 animate-spin" />
          Loading business research...
        </div>
      </div>
    );
  }

  return (
    <div className="min-h-screen bg-neutral-50">
      <Navbar />
      <main className="mx-auto max-w-6xl px-4 py-8 sm:px-6">
        <div className="flex flex-col justify-between gap-4 border-b border-neutral-200 pb-6 sm:flex-row sm:items-center">
          <div>
            <p className="text-xs font-medium uppercase tracking-wider text-neutral-500">
              Research & Verification
            </p>
            <h1 className="mt-1 text-2xl font-semibold tracking-tight text-neutral-950">
              {business?.business_name}
            </h1>
            <p className="mt-0.5 text-sm text-neutral-600">
              {business?.category} · {business?.city}, {business?.country}
            </p>
          </div>
          <button
            type="button"
            disabled={researching}
            onClick={() => void handleRunResearch()}
            className="inline-flex items-center gap-2 rounded-md border border-neutral-300 bg-white px-4 py-2 text-sm font-medium text-neutral-900 shadow-xs hover:bg-neutral-50 disabled:opacity-60"
          >
            {researching ? (
              <Loader2 className="h-4 w-4 animate-spin" />
            ) : (
              <Search className="h-4 w-4" />
            )}
            {researching ? 'Researching Sources...' : 'Run Web & Source Research'}
          </button>
        </div>

        {error && (
          <div className="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            {error}
          </div>
        )}
        {notice && (
          <div className="mt-5 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {notice}
          </div>
        )}

        <div className="mt-6 grid gap-6 lg:grid-cols-12">
          {/* Left column: Disambiguation, Conflicts, Facts */}
          <div className="space-y-6 lg:col-span-8">
            {/* Conflicting Facts Alert */}
            {conflictCount > 0 && (
              <section className="rounded-xl border border-amber-300 bg-amber-50/70 p-5">
                <div className="flex items-start gap-3">
                  <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-amber-700" />
                  <div className="flex-1">
                    <h2 className="text-base font-semibold text-amber-950">
                      Conflicting facts found ({conflictCount}) — owner confirmation required
                    </h2>
                    <p className="mt-1 text-xs text-amber-800">
                      Sources disagree on the values below. Select which value is accurate before generating your website.
                    </p>
                    <div className="mt-4 space-y-4">
                      {Object.entries(conflicts).map(([key, list]) => (
                        <div key={key} className="rounded-lg border border-amber-200 bg-white p-4">
                          <p className="text-xs font-semibold uppercase tracking-wider text-neutral-500">
                            {key.replace(/_/g, ' ')}
                          </p>
                          <div className="mt-2 space-y-2">
                            {list.map((fact) => (
                              <div
                                key={fact.id}
                                className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-neutral-200 px-3 py-2 text-sm"
                              >
                                <div>
                                  <span className="font-medium text-neutral-900">
                                    {fact.fact_value}
                                  </span>
                                  <span className="ml-2 text-xs text-neutral-500">
                                    via {fact.source?.original_filename || fact.source?.source_url || fact.extraction_method}
                                  </span>
                                </div>
                                <button
                                  type="button"
                                  onClick={() => void handleVerifyFact(fact.id)}
                                  className="rounded-md bg-neutral-900 px-3 py-1 text-xs font-medium text-white hover:bg-neutral-800"
                                >
                                  Use this value
                                </button>
                              </div>
                            ))}
                          </div>
                        </div>
                      ))}
                    </div>
                  </div>
                </div>
              </section>
            )}

            {/* Duplicate / Ambiguous Business Matches */}
            {pendingCandidates.length > 0 && (
              <section className="rounded-xl border border-neutral-200 bg-white p-5">
                <h2 className="text-base font-semibold text-neutral-950">
                  Possible business matches from web search
                </h2>
                <p className="mt-1 text-xs text-neutral-600">
                  Multiple businesses may share your name. Confirm which listing belongs to your business so we only import accurate facts.
                </p>
                <div className="mt-4 space-y-3">
                  {pendingCandidates.map((cand) => (
                    <div
                      key={cand.id}
                      className="flex flex-col justify-between gap-3 rounded-lg border border-neutral-200 p-4 sm:flex-row sm:items-center"
                    >
                      <div className="min-w-0">
                        <div className="flex items-center gap-2">
                          <p className="truncate text-sm font-semibold text-neutral-900">
                            {cand.candidate_name}
                          </p>
                          <span className="rounded-full bg-neutral-100 px-2 py-0.5 text-[11px] font-medium text-neutral-700">
                            {Math.round(cand.match_score * 100)}% match
                          </span>
                        </div>
                        <p className="mt-0.5 truncate text-xs text-neutral-500">
                          {cand.domain || cand.source_url} {cand.city ? `· ${cand.city}` : ''}
                        </p>
                        {cand.snippet && (
                          <p className="mt-1 line-clamp-2 text-xs text-neutral-600">{cand.snippet}</p>
                        )}
                      </div>
                      <div className="flex shrink-0 items-center gap-2">
                        <button
                          type="button"
                          onClick={() => void handleCandidateAction(cand.id, 'select')}
                          className="rounded-md bg-neutral-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-neutral-800"
                        >
                          Confirm Match
                        </button>
                        <button
                          type="button"
                          onClick={() => void handleCandidateAction(cand.id, 'reject')}
                          className="rounded-md border border-neutral-200 px-3 py-1.5 text-xs font-medium text-neutral-600 hover:bg-neutral-50"
                        >
                          Not Mine
                        </button>
                      </div>
                    </div>
                  ))}
                </div>
              </section>
            )}

            {/* Facts Table */}
            <section className="rounded-xl border border-neutral-200 bg-white p-5">
              <div className="flex items-center justify-between">
                <div>
                  <h2 className="text-base font-semibold text-neutral-950">
                    Extracted & Verified Business Facts
                  </h2>
                  <p className="mt-0.5 text-xs text-neutral-600">
                    Only verified facts are used when generating or regenerating your website.
                  </p>
                </div>
              </div>

              <div className="mt-4 space-y-2">
                {facts.map((fact) => (
                  <div
                    key={fact.id}
                    className="flex flex-col justify-between gap-2 rounded-lg border border-neutral-200 px-4 py-3 sm:flex-row sm:items-center"
                  >
                    <div className="min-w-0">
                      <div className="flex flex-wrap items-center gap-2">
                        <span className="rounded bg-neutral-100 px-2 py-0.5 text-[11px] font-medium uppercase text-neutral-700">
                          {fact.fact_key.replace(/_/g, ' ')}
                        </span>
                        <span
                          className={`rounded-full px-2 py-0.5 text-[11px] font-medium ${
                            fact.verification_status === 'verified'
                              ? 'bg-emerald-50 text-emerald-700'
                              : fact.verification_status === 'conflicting'
                                ? 'bg-amber-50 text-amber-800'
                                : fact.verification_status === 'rejected'
                                  ? 'bg-neutral-100 text-neutral-500 line-through'
                                  : 'bg-sky-50 text-sky-700'
                          }`}
                        >
                          {fact.verification_status}
                        </span>
                        <span className="text-[11px] text-neutral-400">
                          {fact.source?.original_filename || fact.source?.source_url || fact.extraction_method}
                        </span>
                      </div>
                      <p className="mt-1 text-sm text-neutral-900">{fact.fact_value}</p>
                    </div>

                    <div className="flex shrink-0 items-center gap-1.5">
                      {fact.verification_status !== 'verified' && (
                        <button
                          type="button"
                          onClick={() => void handleVerifyFact(fact.id)}
                          className="inline-flex items-center gap-1 rounded-md border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700 hover:bg-emerald-100"
                        >
                          <CheckCircle2 className="h-3.5 w-3.5" />
                          Verify
                        </button>
                      )}
                      {fact.verification_status !== 'rejected' && (
                        <button
                          type="button"
                          onClick={() => void handleRejectFact(fact.id)}
                          className="inline-flex items-center gap-1 rounded-md border border-neutral-200 px-2.5 py-1 text-xs font-medium text-neutral-600 hover:bg-neutral-100"
                        >
                          <XCircle className="h-3.5 w-3.5" />
                          Reject
                        </button>
                      )}
                    </div>
                  </div>
                ))}
              </div>

              {/* Add verified fact manually */}
              <form
                onSubmit={(e) => void handleAddManualFact(e)}
                className="mt-5 flex flex-col gap-2 rounded-lg border border-neutral-200 bg-neutral-50 p-3 sm:flex-row"
              >
                <select
                  value={newFactKey}
                  onChange={(e) => setNewFactKey(e.target.value)}
                  className="rounded-md border border-neutral-300 bg-white px-2.5 py-1.5 text-sm"
                >
                  <option value="hours">Opening Hours</option>
                  <option value="phone">Phone</option>
                  <option value="email">Email</option>
                  <option value="address">Address</option>
                  <option value="description">Description</option>
                  <option value="offering_with_price">Service / Menu Item + Price</option>
                </select>
                <input
                  type="text"
                  value={newFactValue}
                  onChange={(e) => setNewFactValue(e.target.value)}
                  placeholder="Enter confirmed fact (e.g., Mon–Sun 9:00 AM – 10:00 PM)"
                  className="flex-1 rounded-md border border-neutral-300 bg-white px-3 py-1.5 text-sm focus:border-neutral-900 focus:outline-none"
                />
                <button
                  type="submit"
                  className="inline-flex items-center justify-center gap-1 rounded-md bg-neutral-900 px-3.5 py-1.5 text-sm font-medium text-white hover:bg-neutral-800"
                >
                  <Plus className="h-4 w-4" />
                  Add Verified Fact
                </button>
              </form>
            </section>
          </div>

          {/* Right column: Sources, Missing Info, Generate */}
          <div className="space-y-6 lg:col-span-4">
            {/* Generate Website Card */}
            <section className="rounded-xl border border-neutral-200 bg-white p-5 shadow-xs">
              <div className="flex items-center gap-2">
                <Sparkles className="h-4 w-4 text-neutral-900" />
                <h2 className="text-base font-semibold text-neutral-950">Generate Website</h2>
              </div>
              <p className="mt-1 text-xs text-neutral-600">
                Uses Gemini AI with only your verified facts and uploaded photos.
              </p>

              <div className="mt-4 space-y-3">
                <div>
                  <label className="block text-xs font-medium text-neutral-700">Theme</label>
                  <select
                    value={theme}
                    onChange={(e) => setTheme(e.target.value as WebsiteTheme)}
                    className="mt-1 w-full rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm"
                  >
                    <option value="modern">Modern</option>
                    <option value="minimal">Minimal</option>
                    <option value="professional">Professional</option>
                    <option value="elegant">Elegant</option>
                  </select>
                </div>

                <div>
                  <label className="block text-xs font-medium text-neutral-700">
                    Style or emphasis notes (optional)
                  </label>
                  <textarea
                    rows={2}
                    value={instructions}
                    onChange={(e) => setInstructions(e.target.value)}
                    placeholder="e.g., Emphasize dine-in experience and clear menu prices."
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>

                <button
                  type="button"
                  disabled={generating || conflictCount > 0}
                  onClick={() => void handleGenerateWebsite()}
                  className="flex w-full items-center justify-center gap-2 rounded-md bg-neutral-900 px-4 py-2.5 text-sm font-medium text-white hover:bg-neutral-800 disabled:opacity-50"
                >
                  {generating ? (
                    <>
                      <Loader2 className="h-4 w-4 animate-spin" />
                      Building with Gemini AI...
                    </>
                  ) : (
                    <>
                      <Sparkles className="h-4 w-4" />
                      Build My Website
                    </>
                  )}
                </button>
                {conflictCount > 0 && (
                  <p className="text-[11px] text-amber-700">
                    Resolve the {conflictCount} conflicting fact(s) first before generating.
                  </p>
                )}
              </div>
            </section>

            {/* Missing Information Checklist */}
            {missingFields.length > 0 && (
              <section className="rounded-xl border border-neutral-200 bg-white p-5">
                <h2 className="text-sm font-semibold text-neutral-950">Missing Information</h2>
                <p className="mt-1 text-xs text-neutral-600">
                  We will not invent these. Add them manually on the left or leave them omitted:
                </p>
                <div className="mt-3 flex flex-wrap gap-1.5">
                  {missingFields.map((field) => (
                    <span
                      key={field}
                      className="rounded-full border border-neutral-200 bg-neutral-50 px-2.5 py-0.5 text-xs text-neutral-700"
                    >
                      {field.replace(/_/g, ' ')}
                    </span>
                  ))}
                </div>
              </section>
            )}

            {/* Sources Status */}
            <section className="rounded-xl border border-neutral-200 bg-white p-5">
              <h2 className="text-sm font-semibold text-neutral-950">Sources ({sources.length})</h2>
              <div className="mt-3 space-y-2.5">
                {sources.map((src) => (
                  <div
                    key={src.id}
                    className="rounded-lg border border-neutral-200 px-3 py-2.5 text-xs"
                  >
                    <div className="flex items-center justify-between gap-2">
                      <span className="inline-flex items-center gap-1.5 font-medium text-neutral-800">
                        {src.source_type === 'pdf' || src.source_type === 'image' ? (
                          <FileText className="h-3.5 w-3.5 text-neutral-500" />
                        ) : (
                          <Globe className="h-3.5 w-3.5 text-neutral-500" />
                        )}
                        {src.original_filename || src.source_type.replace(/_/g, ' ')}
                      </span>
                      <span
                        className={`rounded-full px-2 py-0.5 text-[10px] font-medium ${
                          src.processing_status === 'processed'
                            ? 'bg-emerald-50 text-emerald-700'
                            : src.processing_status === 'blocked_by_platform'
                              ? 'bg-amber-50 text-amber-800'
                              : 'bg-neutral-100 text-neutral-600'
                        }`}
                      >
                        {src.processing_status.replace(/_/g, ' ')}
                      </span>
                    </div>
                    {src.source_url && (
                      <a
                        href={src.source_url}
                        target="_blank"
                        rel="noreferrer"
                        className="mt-1 inline-flex items-center gap-1 truncate text-[11px] text-neutral-500 hover:underline"
                      >
                        <ExternalLink className="h-3 w-3" />
                        {src.source_url}
                      </a>
                    )}
                    {src.status_message && (
                      <p className="mt-1 flex items-start gap-1 text-[11px] text-neutral-600">
                        {src.processing_status === 'blocked_by_platform' && (
                          <ShieldAlert className="mt-0.5 h-3 w-3 shrink-0 text-amber-600" />
                        )}
                        {src.status_message}
                      </p>
                    )}
                  </div>
                ))}
              </div>
            </section>
          </div>
        </div>
      </main>
    </div>
  );
}
