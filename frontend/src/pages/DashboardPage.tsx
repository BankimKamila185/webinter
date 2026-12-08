import {
  Building2,
  ExternalLink,
  Eye,
  FileCheck2,
  Globe,
  Loader2,
  Pencil,
  Plus,
  Search,
  Trash2,
} from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { ConfirmModal } from '../components/ConfirmModal';
import { Navbar } from '../components/Navbar';
import { api, ensureCsrfCookie, extractApiError } from '../lib/api';
import type { Business, Website } from '../types';

interface DashboardResponse {
  stats: {
    total_businesses: number;
    total_websites: number;
    published_websites: number;
    draft_websites: number;
  };
  websites: Website[];
  businesses: Array<
    Business & { sources_count?: number; facts_count?: number; websites_count?: number }
  >;
  recent_activity: Array<{
    id: number;
    website_id: number | null;
    prompt_summary: string;
    generation_status: string;
    created_at: string;
  }>;
}

export function DashboardPage() {
  const [data, setData] = useState<DashboardResponse | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [deleteWebsite, setDeleteWebsite] = useState<Website | null>(null);
  const [busyId, setBusyId] = useState<number | null>(null);

  const loadDashboard = useCallback(async () => {
    try {
      const res = await api.get<DashboardResponse>('/dashboard');
      setData(res.data);
    } catch (err) {
      setError(extractApiError(err, 'Could not load dashboard.'));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadDashboard();
  }, [loadDashboard]);

  const handleTogglePublish = async (site: Website) => {
    setError(null);
    setNotice(null);
    setBusyId(site.id);
    try {
      await ensureCsrfCookie();
      const endpoint =
        site.status === 'published' ? `/websites/${site.id}/unpublish` : `/websites/${site.id}/publish`;
      await api.post(endpoint);
      await loadDashboard();
      setNotice(
        site.status === 'published'
          ? `"${site.website_name}" moved to draft.`
          : `"${site.website_name}" is now live at /sites/${site.slug}.`,
      );
    } catch (err) {
      setError(extractApiError(err, 'Could not change publishing status.'));
    } finally {
      setBusyId(null);
    }
  };

  const handleDeleteWebsite = async () => {
    if (!deleteWebsite) return;
    setError(null);
    try {
      await ensureCsrfCookie();
      await api.delete(`/websites/${deleteWebsite.id}`);
      setDeleteWebsite(null);
      await loadDashboard();
      setNotice('Website deleted.');
    } catch (err) {
      setError(extractApiError(err, 'Could not delete website.'));
    }
  };

  return (
    <div className="min-h-screen bg-neutral-50">
      <Navbar />
      <main className="mx-auto max-w-6xl px-4 py-8 sm:px-6">
        <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
          <div>
            <h1 className="text-2xl font-semibold tracking-tight text-neutral-950">Dashboard</h1>
            <p className="mt-1 text-sm text-neutral-600">
              Manage your businesses, source verifications, and generated websites.
            </p>
          </div>
          <Link
            to="/onboarding"
            className="inline-flex items-center justify-center gap-2 rounded-md bg-neutral-900 px-4 py-2.5 text-sm font-medium text-white shadow-xs hover:bg-neutral-800"
          >
            <Plus className="h-4 w-4" />
            Create New Website
          </Link>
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

        {loading || !data ? (
          <div className="mt-12 flex items-center gap-2 text-sm text-neutral-500">
            <Loader2 className="h-4 w-4 animate-spin" />
            Loading your workspace...
          </div>
        ) : (
          <>
            {/* KPI Stats */}
            <div className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
              <div className="rounded-xl border border-neutral-200 bg-white p-5">
                <p className="text-xs font-medium text-neutral-500">Total Businesses</p>
                <p className="mt-2 text-2xl font-semibold text-neutral-950">
                  {data.stats.total_businesses}
                </p>
              </div>
              <div className="rounded-xl border border-neutral-200 bg-white p-5">
                <p className="text-xs font-medium text-neutral-500">Generated Websites</p>
                <p className="mt-2 text-2xl font-semibold text-neutral-950">
                  {data.stats.total_websites}
                </p>
              </div>
              <div className="rounded-xl border border-neutral-200 bg-white p-5">
                <p className="text-xs font-medium text-neutral-500">Published</p>
                <p className="mt-2 text-2xl font-semibold text-emerald-700">
                  {data.stats.published_websites}
                </p>
              </div>
              <div className="rounded-xl border border-neutral-200 bg-white p-5">
                <p className="text-xs font-medium text-neutral-500">Drafts</p>
                <p className="mt-2 text-2xl font-semibold text-neutral-700">
                  {data.stats.draft_websites}
                </p>
              </div>
            </div>

            {/* Websites Grid */}
            <section className="mt-8">
              <h2 className="text-base font-semibold text-neutral-950">Your Websites</h2>
              {data.websites.length === 0 ? (
                <div className="mt-3 rounded-xl border border-dashed border-neutral-300 bg-white p-10 text-center">
                  <Globe className="mx-auto h-7 w-7 text-neutral-400" />
                  <h3 className="mt-3 text-sm font-semibold text-neutral-900">No websites yet</h3>
                  <p className="mt-1 text-xs text-neutral-600">
                    Start by adding your business details, links, and documents.
                  </p>
                  <Link
                    to="/onboarding"
                    className="mt-4 inline-flex items-center gap-1.5 rounded-md bg-neutral-900 px-4 py-2 text-xs font-medium text-white hover:bg-neutral-800"
                  >
                    <Plus className="h-3.5 w-3.5" />
                    Create New Website
                  </Link>
                </div>
              ) : (
                <div className="mt-3 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                  {data.websites.map((site) => (
                    <div
                      key={site.id}
                      className="flex flex-col justify-between rounded-xl border border-neutral-200 bg-white p-5 shadow-xs"
                    >
                      <div>
                        <div className="flex items-start justify-between gap-2">
                          <h3 className="text-base font-semibold text-neutral-950">
                            {site.website_name}
                          </h3>
                          <span
                            className={`rounded-full px-2.5 py-0.5 text-[11px] font-medium ${
                              site.status === 'published'
                                ? 'bg-emerald-50 text-emerald-700'
                                : 'bg-neutral-100 text-neutral-600'
                            }`}
                          >
                            {site.status}
                          </span>
                        </div>
                        <p className="mt-1 text-xs text-neutral-600">
                          {site.business?.category ?? 'Business'} · {site.business?.city ?? ''}
                        </p>
                        <p className="mt-2 font-mono text-[11px] text-neutral-400">
                          /sites/{site.slug}
                        </p>
                        <p className="mt-1 text-[11px] text-neutral-400">
                          Updated {new Date(site.updated_at).toLocaleDateString()}
                        </p>
                      </div>

                      <div className="mt-5 flex flex-wrap items-center gap-2 border-t border-neutral-100 pt-3">
                        <Link
                          to={`/websites/${site.id}/edit`}
                          className="inline-flex items-center gap-1 rounded-md bg-neutral-900 px-2.5 py-1.5 text-xs font-medium text-white hover:bg-neutral-800"
                        >
                          <Pencil className="h-3 w-3" />
                          Edit
                        </Link>
                        <Link
                          to={`/websites/${site.id}/preview`}
                          className="inline-flex items-center gap-1 rounded-md border border-neutral-200 px-2.5 py-1.5 text-xs font-medium text-neutral-700 hover:bg-neutral-50"
                        >
                          <Eye className="h-3 w-3" />
                          Preview
                        </Link>
                        <button
                          type="button"
                          disabled={busyId === site.id}
                          onClick={() => void handleTogglePublish(site)}
                          className="inline-flex items-center gap-1 rounded-md border border-neutral-200 px-2.5 py-1.5 text-xs font-medium text-neutral-700 hover:bg-neutral-50 disabled:opacity-50"
                        >
                          <Globe className="h-3 w-3" />
                          {site.status === 'published' ? 'Unpublish' : 'Publish'}
                        </button>
                        {site.status === 'published' && (
                          <Link
                            to={`/sites/${site.slug}`}
                            target="_blank"
                            className="inline-flex items-center gap-1 rounded-md border border-emerald-200 bg-emerald-50 px-2.5 py-1.5 text-xs font-medium text-emerald-700"
                          >
                            Live
                            <ExternalLink className="h-3 w-3" />
                          </Link>
                        )}
                        <button
                          type="button"
                          onClick={() => setDeleteWebsite(site)}
                          className="ml-auto rounded p-1.5 text-neutral-400 hover:bg-red-50 hover:text-red-600"
                          title="Delete website"
                        >
                          <Trash2 className="h-3.5 w-3.5" />
                        </button>
                      </div>
                    </div>
                  ))}
                </div>
              )}
            </section>

            {/* Businesses & Recent Activity */}
            <div className="mt-10 grid gap-6 lg:grid-cols-12">
              <section className="rounded-xl border border-neutral-200 bg-white p-5 lg:col-span-7">
                <div className="flex items-center gap-2">
                  <Building2 className="h-4 w-4 text-neutral-700" />
                  <h2 className="text-sm font-semibold text-neutral-950">Businesses</h2>
                </div>
                {data.businesses.length === 0 ? (
                  <p className="mt-3 text-xs text-neutral-500">No businesses added yet.</p>
                ) : (
                  <div className="mt-3 divide-y divide-neutral-100">
                    {data.businesses.map((biz) => (
                      <div key={biz.id} className="flex items-center justify-between py-3 text-sm">
                        <div>
                          <p className="font-medium text-neutral-900">{biz.business_name}</p>
                          <p className="text-xs text-neutral-500">
                            {biz.category} · {biz.city} · {biz.facts_count ?? 0} facts ·{' '}
                            {biz.sources_count ?? 0} sources
                          </p>
                        </div>
                        <Link
                          to={`/businesses/${biz.id}/research`}
                          className="inline-flex items-center gap-1.5 rounded-md border border-neutral-200 px-3 py-1.5 text-xs font-medium text-neutral-700 hover:bg-neutral-50"
                        >
                          <Search className="h-3.5 w-3.5" />
                          Research & Build
                        </Link>
                      </div>
                    ))}
                  </div>
                )}
              </section>

              <section className="rounded-xl border border-neutral-200 bg-white p-5 lg:col-span-5">
                <div className="flex items-center gap-2">
                  <FileCheck2 className="h-4 w-4 text-neutral-700" />
                  <h2 className="text-sm font-semibold text-neutral-950">Recent AI Activity</h2>
                </div>
                {data.recent_activity.length === 0 ? (
                  <p className="mt-3 text-xs text-neutral-500">No AI generation runs yet.</p>
                ) : (
                  <ul className="mt-3 space-y-2.5 text-xs">
                    {data.recent_activity.map((act) => (
                      <li
                        key={act.id}
                        className="flex items-center justify-between gap-2 rounded-lg border border-neutral-100 px-3 py-2"
                      >
                        <span className="truncate text-neutral-700">{act.prompt_summary}</span>
                        <span
                          className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-medium ${
                            act.generation_status === 'completed'
                              ? 'bg-emerald-50 text-emerald-700'
                              : act.generation_status === 'failed'
                                ? 'bg-red-50 text-red-700'
                                : 'bg-neutral-100 text-neutral-600'
                          }`}
                        >
                          {act.generation_status}
                        </span>
                      </li>
                    ))}
                  </ul>
                )}
              </section>
            </div>
          </>
        )}
      </main>

      <ConfirmModal
        open={Boolean(deleteWebsite)}
        title="Delete website?"
        description={`This will permanently delete "${deleteWebsite?.website_name ?? ''}" and its sections.`}
        confirmLabel="Delete website"
        destructive
        onConfirm={() => void handleDeleteWebsite()}
        onCancel={() => setDeleteWebsite(null)}
      />
    </div>
  );
}
