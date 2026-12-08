import { ArrowLeft, ExternalLink, Globe, Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { WebsiteRenderer } from '../components/WebsiteRenderer';
import { api, ensureCsrfCookie, extractApiError } from '../lib/api';
import type { Website } from '../types';

export function WebsitePreviewPage() {
  const { id } = useParams<{ id: string }>();
  const [website, setWebsite] = useState<Website | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [publishing, setPublishing] = useState(false);

  useEffect(() => {
    if (!id) return;
    api
      .get<{ website: Website }>(`/websites/${id}`)
      .then((res) => setWebsite(res.data.website))
      .catch((err) => setError(extractApiError(err, 'Could not load preview.')))
      .finally(() => setLoading(false));
  }, [id]);

  const handlePublish = async () => {
    if (!website) return;
    setPublishing(true);
    try {
      await ensureCsrfCookie();
      const { data } = await api.post<{ website: Website }>(`/websites/${website.id}/publish`);
      setWebsite(data.website);
    } catch (err) {
      setError(extractApiError(err, 'Could not publish website.'));
    } finally {
      setPublishing(false);
    }
  };

  if (loading) {
    return (
      <div className="flex min-h-screen items-center justify-center gap-2 text-sm text-neutral-500">
        <Loader2 className="h-4 w-4 animate-spin" />
        Loading preview...
      </div>
    );
  }

  if (error || !website) {
    return (
      <div className="mx-auto max-w-lg px-4 py-16 text-center">
        <p className="text-sm text-red-600">{error || 'Website not found.'}</p>
        <Link to="/dashboard" className="mt-4 inline-block text-sm font-medium underline">
          Back to dashboard
        </Link>
      </div>
    );
  }

  const uploadedImages = (website.business?.sources ?? []).filter((s) => s.source_type === 'image');

  return (
    <div className="min-h-screen bg-white">
      <div className="sticky top-0 z-30 flex items-center justify-between border-b border-neutral-200 bg-neutral-950 px-4 py-2.5 text-white">
        <div className="flex items-center gap-3">
          <Link
            to={`/websites/${website.id}/edit`}
            className="inline-flex items-center gap-1.5 rounded-md border border-white/20 px-2.5 py-1 text-xs hover:bg-white/10"
          >
            <ArrowLeft className="h-3.5 w-3.5" />
            Back to Editor
          </Link>
          <span className="text-xs text-neutral-300">
            Preview Mode · Status: <strong className="text-white">{website.status}</strong>
          </span>
        </div>

        <div className="flex items-center gap-2">
          {website.status === 'published' ? (
            <Link
              to={`/sites/${website.slug}`}
              target="_blank"
              className="inline-flex items-center gap-1.5 rounded-md bg-emerald-600 px-3 py-1 text-xs font-medium text-white hover:bg-emerald-500"
            >
              Open Live URL
              <ExternalLink className="h-3.5 w-3.5" />
            </Link>
          ) : (
            <button
              type="button"
              disabled={publishing}
              onClick={() => void handlePublish()}
              className="inline-flex items-center gap-1.5 rounded-md bg-white px-3 py-1 text-xs font-medium text-neutral-950 hover:bg-neutral-200 disabled:opacity-50"
            >
              <Globe className="h-3.5 w-3.5" />
              {publishing ? 'Publishing...' : 'Publish Live'}
            </button>
          )}
        </div>
      </div>

      <WebsiteRenderer
        websiteName={website.website_name}
        theme={website.theme}
        sections={website.sections ?? []}
        business={website.business}
        uploadedImages={uploadedImages}
      />
    </div>
  );
}
