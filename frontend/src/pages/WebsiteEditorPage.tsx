import {
  ArrowDown,
  ArrowUp,
  Check,
  ExternalLink,
  Eye,
  Globe,
  Loader2,
  Monitor,
  Plus,
  Save,
  Smartphone,
  Sparkles,
  Tablet,
  Trash2,
  X,
} from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { ConfirmModal } from '../components/ConfirmModal';
import { WebsiteRenderer } from '../components/WebsiteRenderer';
import { api, ensureCsrfCookie, extractApiError } from '../lib/api';
import type { SectionType, Source, Website, WebsiteSection, WebsiteTheme } from '../types';

const SECTION_TYPES: { value: SectionType; label: string }[] = [
  { value: 'hero', label: 'Hero' },
  { value: 'about', label: 'About' },
  { value: 'services', label: 'Services' },
  { value: 'products', label: 'Products' },
  { value: 'menu', label: 'Menu' },
  { value: 'gallery', label: 'Gallery' },
  { value: 'features', label: 'Features' },
  { value: 'contact', label: 'Contact' },
  { value: 'location', label: 'Location' },
  { value: 'footer', label: 'Footer' },
];

interface ProposedSection {
  section_type: string;
  section_title: string;
  content_json: Record<string, unknown>;
}

export function WebsiteEditorPage() {
  const { id } = useParams<{ id: string }>();

  const [website, setWebsite] = useState<Website | null>(null);
  const [sections, setSections] = useState<WebsiteSection[]>([]);
  const [selectedSectionId, setSelectedSectionId] = useState<number | null>(null);
  const [viewport, setViewport] = useState<'desktop' | 'tablet' | 'mobile'>('desktop');

  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [regenerating, setRegenerating] = useState(false);
  const [publishing, setPublishing] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const [newSectionType, setNewSectionType] = useState<SectionType>('features');
  const [regenInstructions, setRegenInstructions] = useState('');
  const [proposed, setProposed] = useState<ProposedSection | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<WebsiteSection | null>(null);

  const loadWebsite = useCallback(async () => {
    if (!id) return;
    try {
      const { data } = await api.get<{ website: Website }>(`/websites/${id}`);
      setWebsite(data.website);
      const list = data.website.sections ?? [];
      setSections(list);
      setSelectedSectionId((prev) => prev ?? list[0]?.id ?? null);
    } catch (err) {
      setError(extractApiError(err, 'Could not load website.'));
    } finally {
      setLoading(false);
    }
  }, [id]);

  useEffect(() => {
    void loadWebsite();
  }, [loadWebsite]);

  const activeSection = sections.find((s) => s.id === selectedSectionId) ?? null;
  const uploadedImages: Source[] = (website?.business?.sources ?? []).filter(
    (s) => s.source_type === 'image',
  );

  const updateLocalSection = (sectionId: number, patch: Partial<WebsiteSection>) => {
    setSections((prev) => prev.map((s) => (s.id === sectionId ? { ...s, ...patch } : s)));
  };

  const updateLocalContent = (sectionId: number, field: string, value: unknown) => {
    setSections((prev) =>
      prev.map((s) => {
        if (s.id !== sectionId) return s;
        return {
          ...s,
          content_json: {
            ...(s.content_json ?? {}),
            [field]: value,
          },
        };
      }),
    );
  };

  const handleSaveSectionAndSite = async () => {
    if (!website) return;
    setError(null);
    setNotice(null);
    setSaving(true);
    try {
      await ensureCsrfCookie();
      await api.put(`/websites/${website.id}`, {
        website_name: website.website_name,
        theme: website.theme,
        slug: website.slug,
        section_order: sections.map((s) => s.id),
      });

      if (activeSection) {
        await api.put(`/sections/${activeSection.id}`, {
          section_title: activeSection.section_title,
          content_json: activeSection.content_json,
        });
      }

      await loadWebsite();
      setNotice('Changes saved to MySQL.');
    } catch (err) {
      setError(extractApiError(err, 'Could not save changes.'));
    } finally {
      setSaving(false);
    }
  };

  const handleAddSection = async () => {
    if (!website) return;
    setError(null);
    try {
      await ensureCsrfCookie();
      const { data } = await api.post<{ section: WebsiteSection }>(
        `/websites/${website.id}/sections`,
        {
          section_type: newSectionType,
        },
      );
      setSections((prev) => [...prev, data.section]);
      setSelectedSectionId(data.section.id);
      setNotice(`Added ${data.section.section_title} section.`);
    } catch (err) {
      setError(extractApiError(err, 'Could not add section.'));
    }
  };

  const handleConfirmDeleteSection = async () => {
    if (!deleteTarget) return;
    setError(null);
    try {
      await ensureCsrfCookie();
      await api.delete(`/sections/${deleteTarget.id}`);
      const remaining = sections.filter((s) => s.id !== deleteTarget.id);
      setSections(remaining);
      if (selectedSectionId === deleteTarget.id) {
        setSelectedSectionId(remaining[0]?.id ?? null);
      }
      setDeleteTarget(null);
      setNotice('Section removed.');
    } catch (err) {
      setError(extractApiError(err, 'Could not remove section.'));
    }
  };

  const handleMoveSection = async (index: number, direction: -1 | 1) => {
    const targetIdx = index + direction;
    if (targetIdx < 0 || targetIdx >= sections.length || !website) return;
    const reordered = [...sections];
    const [item] = reordered.splice(index, 1);
    reordered.splice(targetIdx, 0, item);
    setSections(reordered);

    try {
      await ensureCsrfCookie();
      await api.put(`/websites/${website.id}`, {
        section_order: reordered.map((s) => s.id),
      });
    } catch (err) {
      setError(extractApiError(err, 'Could not reorder sections.'));
    }
  };

  const handleRegenerateSection = async () => {
    if (!activeSection) return;
    setError(null);
    setNotice(null);
    setRegenerating(true);
    try {
      await ensureCsrfCookie();
      const { data } = await api.post<{ proposed: ProposedSection }>(
        `/sections/${activeSection.id}/regenerate`,
        {
          instructions: regenInstructions.trim() || null,
          apply: false,
        },
      );
      setProposed(data.proposed);
    } catch (err) {
      setError(extractApiError(err, 'Could not regenerate section with Gemini AI.'));
    } finally {
      setRegenerating(false);
    }
  };

  const handleAcceptProposed = async () => {
    if (!activeSection || !proposed) return;
    setError(null);
    try {
      await ensureCsrfCookie();
      const { data } = await api.put<{ section: WebsiteSection }>(`/sections/${activeSection.id}`, {
        section_title: proposed.section_title,
        content_json: proposed.content_json,
      });
      setSections((prev) => prev.map((s) => (s.id === data.section.id ? data.section : s)));
      setProposed(null);
      setRegenInstructions('');
      setNotice('Accepted AI-regenerated section.');
    } catch (err) {
      setError(extractApiError(err, 'Could not apply proposed section.'));
    }
  };

  const handleTogglePublish = async () => {
    if (!website) return;
    setError(null);
    setNotice(null);
    setPublishing(true);
    try {
      await ensureCsrfCookie();
      const endpoint =
        website.status === 'published'
          ? `/websites/${website.id}/unpublish`
          : `/websites/${website.id}/publish`;
      const { data } = await api.post<{ website: Website }>(endpoint);
      setWebsite(data.website);
      setNotice(
        data.website.status === 'published'
          ? `Published at /sites/${data.website.slug}`
          : 'Website unpublished (back to draft).',
      );
    } catch (err) {
      setError(extractApiError(err, 'Could not update publishing status.'));
    } finally {
      setPublishing(false);
    }
  };

  if (loading || !website) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-neutral-50 text-sm text-neutral-500">
        {error || 'Loading website editor...'}
      </div>
    );
  }

  const content = (activeSection?.content_json ?? {}) as Record<string, unknown>;
  const items = Array.isArray(content.items)
    ? (content.items as Array<{ title: string; description?: string | null; price?: string | null }>)
    : [];
  const selectedImageIds = Array.isArray(content.image_source_ids)
    ? (content.image_source_ids as number[])
    : [];

  return (
    <div className="flex h-screen flex-col bg-neutral-100">
      {/* Top Toolbar */}
      <header className="flex h-14 shrink-0 items-center justify-between border-b border-neutral-200 bg-white px-4">
        <div className="flex items-center gap-3">
          <Link
            to="/dashboard"
            className="rounded-md border border-neutral-200 px-2.5 py-1 text-xs font-medium text-neutral-700 hover:bg-neutral-50"
          >
            Dashboard
          </Link>
          <span className="text-sm font-semibold text-neutral-900">{website.website_name}</span>
          <span
            className={`rounded-full px-2 py-0.5 text-[11px] font-medium ${
              website.status === 'published'
                ? 'bg-emerald-50 text-emerald-700'
                : 'bg-neutral-100 text-neutral-600'
            }`}
          >
            {website.status}
          </span>
        </div>

        {/* Viewport Toggles */}
        <div className="hidden items-center gap-1 rounded-lg border border-neutral-200 bg-neutral-50 p-0.5 md:flex">
          <button
            type="button"
            onClick={() => setViewport('desktop')}
            className={`rounded-md p-1.5 ${
              viewport === 'desktop' ? 'bg-white text-neutral-900 shadow-xs' : 'text-neutral-500'
            }`}
            title="Desktop preview"
          >
            <Monitor className="h-4 w-4" />
          </button>
          <button
            type="button"
            onClick={() => setViewport('tablet')}
            className={`rounded-md p-1.5 ${
              viewport === 'tablet' ? 'bg-white text-neutral-900 shadow-xs' : 'text-neutral-500'
            }`}
            title="Tablet preview"
          >
            <Tablet className="h-4 w-4" />
          </button>
          <button
            type="button"
            onClick={() => setViewport('mobile')}
            className={`rounded-md p-1.5 ${
              viewport === 'mobile' ? 'bg-white text-neutral-900 shadow-xs' : 'text-neutral-500'
            }`}
            title="Mobile preview"
          >
            <Smartphone className="h-4 w-4" />
          </button>
        </div>

        <div className="flex items-center gap-2">
          <Link
            to={`/websites/${website.id}/preview`}
            className="inline-flex items-center gap-1.5 rounded-md border border-neutral-200 px-3 py-1.5 text-xs font-medium text-neutral-700 hover:bg-neutral-50"
          >
            <Eye className="h-3.5 w-3.5" />
            Preview
          </Link>
          <button
            type="button"
            disabled={saving}
            onClick={() => void handleSaveSectionAndSite()}
            className="inline-flex items-center gap-1.5 rounded-md border border-neutral-300 bg-white px-3 py-1.5 text-xs font-medium text-neutral-900 hover:bg-neutral-50 disabled:opacity-50"
          >
            <Save className="h-3.5 w-3.5" />
            {saving ? 'Saving...' : 'Save'}
          </button>
          <button
            type="button"
            disabled={publishing}
            onClick={() => void handleTogglePublish()}
            className="inline-flex items-center gap-1.5 rounded-md bg-neutral-900 px-3.5 py-1.5 text-xs font-medium text-white hover:bg-neutral-800 disabled:opacity-50"
          >
            <Globe className="h-3.5 w-3.5" />
            {website.status === 'published' ? 'Unpublish' : 'Publish'}
          </button>
          {website.status === 'published' && (
            <Link
              to={`/sites/${website.slug}`}
              target="_blank"
              className="inline-flex items-center gap-1 rounded-md border border-emerald-200 bg-emerald-50 px-2.5 py-1.5 text-xs font-medium text-emerald-700 hover:bg-emerald-100"
            >
              Live
              <ExternalLink className="h-3 w-3" />
            </Link>
          )}
        </div>
      </header>

      {(error || notice) && (
        <div
          className={`border-b px-4 py-2 text-xs font-medium ${
            error
              ? 'border-red-200 bg-red-50 text-red-700'
              : 'border-emerald-200 bg-emerald-50 text-emerald-800'
          }`}
        >
          {error || notice}
        </div>
      )}

      {/* 3-Pane Editor Workspace */}
      <div className="flex min-h-0 flex-1">
        {/* Left Sidebar: Sections */}
        <aside className="flex w-64 shrink-0 flex-col border-r border-neutral-200 bg-white">
          <div className="border-b border-neutral-200 px-4 py-3">
            <h2 className="text-xs font-semibold uppercase tracking-wider text-neutral-500">
              Sections
            </h2>
          </div>

          <div className="flex-1 space-y-1 overflow-y-auto p-2.5">
            {sections.map((section, idx) => {
              const active = section.id === selectedSectionId;
              return (
                <div
                  key={section.id}
                  onClick={() => {
                    setSelectedSectionId(section.id);
                    setProposed(null);
                  }}
                  className={`flex cursor-pointer items-center justify-between rounded-lg px-2.5 py-2 text-xs transition ${
                    active
                      ? 'bg-neutral-900 text-white'
                      : 'text-neutral-700 hover:bg-neutral-100'
                  }`}
                >
                  <div className="min-w-0 truncate">
                    <span className="font-medium">{section.section_title}</span>
                    <span className={`ml-1.5 text-[10px] ${active ? 'text-neutral-300' : 'text-neutral-400'}`}>
                      {section.section_type}
                    </span>
                  </div>
                  <div className="flex shrink-0 items-center gap-0.5" onClick={(e) => e.stopPropagation()}>
                    <button
                      type="button"
                      disabled={idx === 0}
                      onClick={() => void handleMoveSection(idx, -1)}
                      className="rounded p-1 opacity-75 hover:opacity-100 disabled:opacity-25"
                      title="Move up"
                    >
                      <ArrowUp className="h-3 w-3" />
                    </button>
                    <button
                      type="button"
                      disabled={idx === sections.length - 1}
                      onClick={() => void handleMoveSection(idx, 1)}
                      className="rounded p-1 opacity-75 hover:opacity-100 disabled:opacity-25"
                      title="Move down"
                    >
                      <ArrowDown className="h-3 w-3" />
                    </button>
                    <button
                      type="button"
                      onClick={() => setDeleteTarget(section)}
                      className="rounded p-1 opacity-75 hover:text-red-400 hover:opacity-100"
                      title="Remove section"
                    >
                      <Trash2 className="h-3 w-3" />
                    </button>
                  </div>
                </div>
              );
            })}
          </div>

          <div className="border-t border-neutral-200 p-3">
            <label className="block text-[11px] font-medium text-neutral-500">Add section</label>
            <div className="mt-1.5 flex gap-1.5">
              <select
                value={newSectionType}
                onChange={(e) => setNewSectionType(e.target.value as SectionType)}
                className="flex-1 rounded-md border border-neutral-300 bg-white px-2 py-1.5 text-xs"
              >
                {SECTION_TYPES.map((t) => (
                  <option key={t.value} value={t.value}>
                    {t.label}
                  </option>
                ))}
              </select>
              <button
                type="button"
                onClick={() => void handleAddSection()}
                className="inline-flex items-center rounded-md bg-neutral-900 px-2.5 py-1.5 text-xs font-medium text-white hover:bg-neutral-800"
                title="Add section"
              >
                <Plus className="h-3.5 w-3.5" />
              </button>
            </div>
          </div>
        </aside>

        {/* Center: Live Preview */}
        <main className="flex-1 overflow-y-auto p-4 sm:p-6">
          {proposed && (
            <div className="mx-auto mb-4 max-w-5xl rounded-xl border border-amber-300 bg-amber-50 p-4 shadow-xs">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                  <p className="text-xs font-semibold uppercase tracking-wider text-amber-800">
                    Proposed AI Regeneration — {proposed.section_title}
                  </p>
                  <p className="mt-0.5 text-sm font-medium text-neutral-900">
                    {String(proposed.content_json.heading ?? '')}
                  </p>
                  {typeof proposed.content_json.subheading === 'string' && (
                    <p className="mt-1 text-xs text-neutral-700">{proposed.content_json.subheading}</p>
                  )}
                  {typeof proposed.content_json.body === 'string' && (
                    <p className="mt-1 line-clamp-3 text-xs text-neutral-600">
                      {proposed.content_json.body}
                    </p>
                  )}
                </div>
                <div className="flex items-center gap-2">
                  <button
                    type="button"
                    onClick={() => void handleAcceptProposed()}
                    className="inline-flex items-center gap-1 rounded-md bg-neutral-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-neutral-800"
                  >
                    <Check className="h-3.5 w-3.5" />
                    Accept Change
                  </button>
                  <button
                    type="button"
                    onClick={() => setProposed(null)}
                    className="inline-flex items-center gap-1 rounded-md border border-neutral-300 bg-white px-3 py-1.5 text-xs font-medium text-neutral-700 hover:bg-neutral-50"
                  >
                    <X className="h-3.5 w-3.5" />
                    Reject
                  </button>
                </div>
              </div>
            </div>
          )}

          <div
            className={`mx-auto overflow-hidden rounded-xl border border-neutral-200 bg-white shadow-sm transition-all ${
              viewport === 'mobile'
                ? 'max-w-[390px]'
                : viewport === 'tablet'
                  ? 'max-w-[768px]'
                  : 'max-w-5xl'
            }`}
          >
            <WebsiteRenderer
              websiteName={website.website_name}
              theme={website.theme}
              sections={sections}
              business={website.business}
              uploadedImages={uploadedImages}
              activeSectionId={selectedSectionId}
              onSelectSection={(secId) => {
                setSelectedSectionId(secId);
                setProposed(null);
              }}
            />
          </div>
        </main>

        {/* Right Sidebar: Section & Theme Settings */}
        <aside className="w-80 shrink-0 overflow-y-auto border-l border-neutral-200 bg-white p-4">
          {/* Site / Theme Settings */}
          <div className="border-b border-neutral-200 pb-4">
            <h2 className="text-xs font-semibold uppercase tracking-wider text-neutral-500">
              Site Settings
            </h2>
            <div className="mt-3 space-y-3">
              <div>
                <label className="block text-xs font-medium text-neutral-700">Website Name</label>
                <input
                  type="text"
                  value={website.website_name}
                  onChange={(e) => setWebsite({ ...website, website_name: e.target.value })}
                  className="mt-1 w-full rounded-md border border-neutral-300 px-2.5 py-1.5 text-xs"
                />
              </div>
              <div>
                <label className="block text-xs font-medium text-neutral-700">Theme</label>
                <select
                  value={website.theme}
                  onChange={(e) => setWebsite({ ...website, theme: e.target.value as WebsiteTheme })}
                  className="mt-1 w-full rounded-md border border-neutral-300 bg-white px-2.5 py-1.5 text-xs"
                >
                  <option value="modern">Modern</option>
                  <option value="minimal">Minimal</option>
                  <option value="professional">Professional</option>
                  <option value="elegant">Elegant</option>
                </select>
              </div>
              <div>
                <label className="block text-xs font-medium text-neutral-700">Public Slug</label>
                <input
                  type="text"
                  value={website.slug}
                  onChange={(e) => setWebsite({ ...website, slug: e.target.value.toLowerCase() })}
                  className="mt-1 w-full rounded-md border border-neutral-300 px-2.5 py-1.5 font-mono text-xs"
                />
                <p className="mt-0.5 text-[11px] text-neutral-400">/sites/{website.slug}</p>
              </div>
            </div>
          </div>

          {/* Active Section Settings */}
          {activeSection ? (
            <div className="pt-4">
              <div className="flex items-center justify-between">
                <h2 className="text-xs font-semibold uppercase tracking-wider text-neutral-500">
                  Edit: {activeSection.section_type}
                </h2>
              </div>

              {/* AI Regenerate Box */}
              <div className="mt-3 rounded-lg border border-neutral-200 bg-neutral-50 p-3">
                <label className="block text-[11px] font-medium text-neutral-700">
                  Regenerate this section with Gemini AI
                </label>
                <input
                  type="text"
                  value={regenInstructions}
                  onChange={(e) => setRegenInstructions(e.target.value)}
                  placeholder="Optional instruction (e.g. shorter copy)"
                  className="mt-1.5 w-full rounded-md border border-neutral-300 bg-white px-2.5 py-1.5 text-xs"
                />
                <button
                  type="button"
                  disabled={regenerating}
                  onClick={() => void handleRegenerateSection()}
                  className="mt-2 flex w-full items-center justify-center gap-1.5 rounded-md bg-neutral-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-neutral-800 disabled:opacity-50"
                >
                  {regenerating ? (
                    <Loader2 className="h-3.5 w-3.5 animate-spin" />
                  ) : (
                    <Sparkles className="h-3.5 w-3.5" />
                  )}
                  {regenerating ? 'Regenerating...' : 'Regenerate with AI'}
                </button>
              </div>

              <div className="mt-4 space-y-3">
                <div>
                  <label className="block text-xs font-medium text-neutral-700">Section Title</label>
                  <input
                    type="text"
                    value={activeSection.section_title}
                    onChange={(e) =>
                      updateLocalSection(activeSection.id, { section_title: e.target.value })
                    }
                    className="mt-1 w-full rounded-md border border-neutral-300 px-2.5 py-1.5 text-xs"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-neutral-700">Heading</label>
                  <input
                    type="text"
                    value={String(content.heading ?? '')}
                    onChange={(e) => updateLocalContent(activeSection.id, 'heading', e.target.value)}
                    className="mt-1 w-full rounded-md border border-neutral-300 px-2.5 py-1.5 text-xs"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-neutral-700">Subheading</label>
                  <textarea
                    rows={2}
                    value={String(content.subheading ?? '')}
                    onChange={(e) =>
                      updateLocalContent(activeSection.id, 'subheading', e.target.value || null)
                    }
                    className="mt-1 w-full rounded-md border border-neutral-300 px-2.5 py-1.5 text-xs"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-neutral-700">Body</label>
                  <textarea
                    rows={4}
                    value={String(content.body ?? '')}
                    onChange={(e) =>
                      updateLocalContent(activeSection.id, 'body', e.target.value || null)
                    }
                    className="mt-1 w-full rounded-md border border-neutral-300 px-2.5 py-1.5 text-xs"
                  />
                </div>

                {['contact', 'location'].includes(activeSection.section_type) && (
                  <>
                    <div>
                      <label className="block text-xs font-medium text-neutral-700">Phone</label>
                      <input
                        type="text"
                        value={String(content.phone ?? '')}
                        onChange={(e) =>
                          updateLocalContent(activeSection.id, 'phone', e.target.value || null)
                        }
                        className="mt-1 w-full rounded-md border border-neutral-300 px-2.5 py-1.5 text-xs"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-medium text-neutral-700">Email</label>
                      <input
                        type="text"
                        value={String(content.email ?? '')}
                        onChange={(e) =>
                          updateLocalContent(activeSection.id, 'email', e.target.value || null)
                        }
                        className="mt-1 w-full rounded-md border border-neutral-300 px-2.5 py-1.5 text-xs"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-medium text-neutral-700">Address</label>
                      <input
                        type="text"
                        value={String(content.address ?? '')}
                        onChange={(e) =>
                          updateLocalContent(activeSection.id, 'address', e.target.value || null)
                        }
                        className="mt-1 w-full rounded-md border border-neutral-300 px-2.5 py-1.5 text-xs"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-medium text-neutral-700">Hours</label>
                      <input
                        type="text"
                        value={String(content.hours ?? '')}
                        onChange={(e) =>
                          updateLocalContent(activeSection.id, 'hours', e.target.value || null)
                        }
                        className="mt-1 w-full rounded-md border border-neutral-300 px-2.5 py-1.5 text-xs"
                      />
                    </div>
                  </>
                )}

                {['services', 'products', 'menu', 'features'].includes(activeSection.section_type) && (
                  <div className="border-t border-neutral-200 pt-3">
                    <div className="flex items-center justify-between">
                      <label className="text-xs font-medium text-neutral-700">Items</label>
                      <button
                        type="button"
                        onClick={() =>
                          updateLocalContent(activeSection.id, 'items', [
                            ...items,
                            { title: 'New Item', description: '', price: '' },
                          ])
                        }
                        className="text-xs font-medium text-neutral-900 underline"
                      >
                        + Add item
                      </button>
                    </div>
                    <div className="mt-2 space-y-2">
                      {items.map((item, idx) => (
                        <div key={idx} className="rounded-md border border-neutral-200 p-2 space-y-1.5">
                          <div className="flex gap-1.5">
                            <input
                              type="text"
                              value={item.title}
                              onChange={(e) => {
                                const next = [...items];
                                next[idx] = { ...next[idx], title: e.target.value };
                                updateLocalContent(activeSection.id, 'items', next);
                              }}
                              placeholder="Title"
                              className="flex-1 rounded border border-neutral-300 px-2 py-1 text-xs"
                            />
                            <input
                              type="text"
                              value={item.price ?? ''}
                              onChange={(e) => {
                                const next = [...items];
                                next[idx] = { ...next[idx], price: e.target.value || null };
                                updateLocalContent(activeSection.id, 'items', next);
                              }}
                              placeholder="Price"
                              className="w-20 rounded border border-neutral-300 px-2 py-1 text-xs"
                            />
                            <button
                              type="button"
                              onClick={() => {
                                const next = items.filter((_, i) => i !== idx);
                                updateLocalContent(activeSection.id, 'items', next);
                              }}
                              className="text-neutral-400 hover:text-red-600"
                            >
                              <Trash2 className="h-3.5 w-3.5" />
                            </button>
                          </div>
                          <input
                            type="text"
                            value={item.description ?? ''}
                            onChange={(e) => {
                              const next = [...items];
                              next[idx] = { ...next[idx], description: e.target.value || null };
                              updateLocalContent(activeSection.id, 'items', next);
                            }}
                            placeholder="Description"
                            className="w-full rounded border border-neutral-300 px-2 py-1 text-xs"
                          />
                        </div>
                      ))}
                    </div>
                  </div>
                )}

                {/* Uploaded Image Selector */}
                {uploadedImages.length > 0 && (
                  <div className="border-t border-neutral-200 pt-3">
                    <label className="block text-xs font-medium text-neutral-700">
                      Business Photos
                    </label>
                    <div className="mt-2 space-y-1.5">
                      {uploadedImages.map((img) => {
                        const checked = selectedImageIds.includes(img.id);
                        return (
                          <label
                            key={img.id}
                            className="flex cursor-pointer items-center gap-2 rounded border border-neutral-200 px-2.5 py-1.5 text-xs"
                          >
                            <input
                              type="checkbox"
                              checked={checked}
                              onChange={() => {
                                const next = checked
                                  ? selectedImageIds.filter((i) => i !== img.id)
                                  : [...selectedImageIds, img.id];
                                updateLocalContent(activeSection.id, 'image_source_ids', next);
                              }}
                            />
                            <span className="truncate">{img.original_filename || `Image #${img.id}`}</span>
                          </label>
                        );
                      })}
                    </div>
                  </div>
                )}
              </div>
            </div>
          ) : (
            <p className="pt-4 text-xs text-neutral-500">Select a section on the left to edit.</p>
          )}
        </aside>
      </div>

      <ConfirmModal
        open={Boolean(deleteTarget)}
        title="Remove section?"
        description={`Are you sure you want to remove "${deleteTarget?.section_title ?? ''}" from this website?`}
        confirmLabel="Remove section"
        destructive
        onConfirm={() => void handleConfirmDeleteSection()}
        onCancel={() => setDeleteTarget(null)}
      />
    </div>
  );
}
