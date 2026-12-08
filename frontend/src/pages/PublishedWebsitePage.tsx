import { Loader2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { WebsiteRenderer } from '../components/WebsiteRenderer';
import { api } from '../lib/api';
import type { Website } from '../types';

export function PublishedWebsitePage() {
  const { slug } = useParams<{ slug: string }>();
  const [website, setWebsite] = useState<Website | null>(null);
  const [loading, setLoading] = useState(true);
  const [notFound, setNotFound] = useState(false);

  useEffect(() => {
    if (!slug) return;
    api
      .get<{ website: Website }>(`/public/sites/${encodeURIComponent(slug)}`)
      .then((res) => setWebsite(res.data.website))
      .catch(() => setNotFound(true))
      .finally(() => setLoading(false));
  }, [slug]);

  if (loading) {
    return (
      <div className="flex min-h-screen items-center justify-center gap-2 bg-white text-sm text-neutral-500">
        <Loader2 className="h-4 w-4 animate-spin" />
        Loading website...
      </div>
    );
  }

  if (notFound || !website) {
    return (
      <div className="flex min-h-screen flex-col items-center justify-center bg-neutral-50 px-4 text-center">
        <h1 className="text-2xl font-semibold text-neutral-950">Website not found</h1>
        <p className="mt-2 max-w-md text-sm text-neutral-600">
          This website either does not exist or has not been published by its owner yet.
        </p>
        <Link
          to="/"
          className="mt-6 rounded-md bg-neutral-900 px-4 py-2 text-sm font-medium text-white hover:bg-neutral-800"
        >
          Go to AI Builds My Website
        </Link>
      </div>
    );
  }

  const uploadedImages = (website.business?.sources ?? []).filter((s) => s.source_type === 'image');

  return (
    <WebsiteRenderer
      websiteName={website.website_name}
      theme={website.theme}
      sections={website.sections ?? []}
      business={website.business}
      uploadedImages={uploadedImages}
      publicSlug={website.slug}
    />
  );
}
