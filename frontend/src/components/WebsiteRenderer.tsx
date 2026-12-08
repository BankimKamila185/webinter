import { Mail, MapPin, Phone, Clock, Image as ImageIcon } from 'lucide-react';
import type { Business, Source, WebsiteSection, WebsiteTheme } from '../types';

interface WebsiteRendererProps {
  websiteName: string;
  theme: WebsiteTheme;
  sections: WebsiteSection[];
  business?: Business;
  uploadedImages?: Source[];
  publicSlug?: string;
  activeSectionId?: number | null;
  onSelectSection?: (sectionId: number) => void;
}

interface SectionItem {
  title: string;
  description?: string | null;
  price?: string | null;
}

const THEME_CLASSES: Record<
  WebsiteTheme,
  {
    wrapper: string;
    heroBg: string;
    card: string;
    accentBtn: string;
    badge: string;
    headingFont: string;
    mutedSection: string;
  }
> = {
  modern: {
    wrapper: 'bg-white text-neutral-900',
    heroBg: 'bg-neutral-950 text-white',
    card: 'rounded-xl border border-neutral-200 bg-white p-6 shadow-xs',
    accentBtn: 'rounded-md bg-neutral-900 text-white hover:bg-neutral-800',
    badge: 'bg-neutral-100 text-neutral-700',
    headingFont: 'tracking-tight font-semibold',
    mutedSection: 'bg-neutral-50 border-y border-neutral-200/80',
  },
  minimal: {
    wrapper: 'bg-[#FBFBFA] text-neutral-900',
    heroBg: 'bg-[#F7F6F3] text-neutral-950 border-b border-neutral-200',
    card: 'rounded-lg border border-neutral-200 bg-white p-6',
    accentBtn: 'rounded-md bg-neutral-900 text-white hover:bg-neutral-800',
    badge: 'bg-neutral-100 text-neutral-600',
    headingFont: 'tracking-tight font-medium',
    mutedSection: 'bg-white border-y border-neutral-200',
  },
  professional: {
    wrapper: 'bg-white text-slate-900',
    heroBg: 'bg-slate-900 text-white',
    card: 'rounded-lg border border-slate-200 bg-white p-6 shadow-xs',
    accentBtn: 'rounded-md bg-slate-900 text-white hover:bg-slate-800',
    badge: 'bg-slate-100 text-slate-700',
    headingFont: 'tracking-tight font-semibold',
    mutedSection: 'bg-slate-50 border-y border-slate-200',
  },
  elegant: {
    wrapper: 'bg-[#FCFBF9] text-stone-900',
    heroBg: 'bg-stone-900 text-stone-50',
    card: 'rounded-xl border border-stone-200 bg-white p-6',
    accentBtn: 'rounded-md bg-stone-900 text-stone-50 hover:bg-stone-800',
    badge: 'bg-stone-100 text-stone-700',
    headingFont: 'font-serif tracking-tight font-normal',
    mutedSection: 'bg-stone-100/60 border-y border-stone-200',
  },
};

function resolveImageUrl(sourceId: number, publicSlug?: string): string {
  if (publicSlug) {
    return `/api/public/sites/${encodeURIComponent(publicSlug)}/media/${sourceId}`;
  }
  return `/api/sources/${sourceId}/file?inline=1`;
}

function ImagePlaceholder({ label }: { label: string }) {
  return (
    <div className="flex flex-col items-center justify-center rounded-lg border border-dashed border-neutral-300 bg-neutral-100/70 px-4 py-10 text-center text-neutral-500">
      <ImageIcon className="h-6 w-6 text-neutral-400" />
      <p className="mt-2 text-xs font-medium">{label}</p>
      <p className="mt-0.5 text-[11px] text-neutral-400">
        Upload a business photo to replace this placeholder
      </p>
    </div>
  );
}

function parseContent(section: WebsiteSection) {
  const c = section.content_json ?? {};
  return {
    heading: typeof c.heading === 'string' && c.heading.trim() ? c.heading : section.section_title,
    subheading: typeof c.subheading === 'string' ? c.subheading : null,
    body: typeof c.body === 'string' ? c.body : null,
    ctaLabel: typeof c.cta_label === 'string' ? c.cta_label : null,
    ctaTarget: typeof c.cta_target === 'string' ? c.cta_target : null,
    phone: typeof c.phone === 'string' ? c.phone : null,
    email: typeof c.email === 'string' ? c.email : null,
    address: typeof c.address === 'string' ? c.address : null,
    hours: typeof c.hours === 'string' ? c.hours : null,
    items: Array.isArray(c.items) ? (c.items as SectionItem[]) : [],
    imageSourceIds: Array.isArray(c.image_source_ids)
      ? (c.image_source_ids as number[]).filter((n) => typeof n === 'number')
      : [],
  };
}

export function WebsiteRenderer({
  websiteName,
  theme,
  sections,
  business,
  uploadedImages = [],
  publicSlug,
  activeSectionId,
  onSelectSection,
}: WebsiteRendererProps) {
  const styles = THEME_CLASSES[theme] ?? THEME_CLASSES.modern;
  const availableImageIds = new Set(uploadedImages.map((img) => img.id));

  const renderSection = (section: WebsiteSection) => {
    const data = parseContent(section);
    const validImages = data.imageSourceIds.filter((id) => availableImageIds.has(id));

    switch (section.section_type) {
      case 'hero':
        return (
          <section className={`px-6 py-16 sm:px-10 sm:py-24 ${styles.heroBg}`}>
            <div className="mx-auto grid max-w-5xl items-center gap-10 md:grid-cols-12">
              <div className={validImages.length > 0 ? 'md:col-span-7' : 'md:col-span-10'}>
                {business?.category && (
                  <span className="inline-block rounded-full border border-current/20 px-3 py-1 text-xs font-medium opacity-85">
                    {business.category} · {business.city}
                  </span>
                )}
                <h1 className={`mt-4 text-3xl sm:text-5xl sm:leading-[1.1] ${styles.headingFont}`}>
                  {data.heading}
                </h1>
                {data.subheading && (
                  <p className="mt-4 max-w-2xl text-base leading-relaxed opacity-85 sm:text-lg">
                    {data.subheading}
                  </p>
                )}
                {data.body && (
                  <p className="mt-3 max-w-2xl text-sm leading-relaxed opacity-75">{data.body}</p>
                )}
                {data.ctaLabel && (
                  <div className="mt-7">
                    <a
                      href={data.ctaTarget || '#contact'}
                      className="inline-flex items-center rounded-md bg-white px-5 py-2.5 text-sm font-medium text-neutral-950 transition hover:opacity-90"
                    >
                      {data.ctaLabel}
                    </a>
                  </div>
                )}
              </div>
              {validImages.length > 0 && (
                <div className="md:col-span-5">
                  <img
                    src={resolveImageUrl(validImages[0], publicSlug)}
                    alt={websiteName}
                    className="h-64 w-full rounded-xl object-cover shadow-md sm:h-72"
                  />
                </div>
              )}
            </div>
          </section>
        );

      case 'about':
        return (
          <section id="about" className="px-6 py-16 sm:px-10">
            <div className="mx-auto max-w-5xl">
              <div className="grid gap-8 md:grid-cols-12 md:items-start">
                <div className="md:col-span-7">
                  <h2 className={`text-2xl sm:text-3xl ${styles.headingFont}`}>{data.heading}</h2>
                  {data.subheading && (
                    <p className="mt-2 text-base font-medium text-neutral-700">{data.subheading}</p>
                  )}
                  {data.body && (
                    <p className="mt-4 whitespace-pre-line text-sm leading-relaxed text-neutral-600 sm:text-base">
                      {data.body}
                    </p>
                  )}
                </div>
                <div className="md:col-span-5">
                  {validImages.length > 0 ? (
                    <img
                      src={resolveImageUrl(validImages[0], publicSlug)}
                      alt={data.heading}
                      className="h-60 w-full rounded-xl border border-neutral-200 object-cover"
                    />
                  ) : (
                    <ImagePlaceholder label="Business photo" />
                  )}
                </div>
              </div>
            </div>
          </section>
        );

      case 'services':
      case 'products':
      case 'menu':
      case 'features':
        return (
          <section id={section.section_type} className={`px-6 py-16 sm:px-10 ${styles.mutedSection}`}>
            <div className="mx-auto max-w-5xl">
              <h2 className={`text-2xl sm:text-3xl ${styles.headingFont}`}>{data.heading}</h2>
              {data.subheading && (
                <p className="mt-2 max-w-2xl text-sm text-neutral-600 sm:text-base">
                  {data.subheading}
                </p>
              )}
              {data.body && (
                <p className="mt-3 max-w-2xl text-sm leading-relaxed text-neutral-600">
                  {data.body}
                </p>
              )}

              {data.items.length > 0 ? (
                <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                  {data.items.map((item, idx) => (
                    <div key={`${item.title}-${idx}`} className={styles.card}>
                      <div className="flex items-start justify-between gap-3">
                        <h3 className="text-base font-semibold text-neutral-900">{item.title}</h3>
                        {item.price && (
                          <span className={`shrink-0 rounded-md px-2 py-0.5 text-xs font-medium ${styles.badge}`}>
                            {item.price}
                          </span>
                        )}
                      </div>
                      {item.description && (
                        <p className="mt-2 text-sm leading-relaxed text-neutral-600">
                          {item.description}
                        </p>
                      )}
                    </div>
                  ))}
                </div>
              ) : (
                <p className="mt-6 rounded-lg border border-dashed border-neutral-300 bg-white px-4 py-6 text-sm text-neutral-500">
                  No verified items added to this section yet. Edit this section or add details from your price list/PDF.
                </p>
              )}
            </div>
          </section>
        );

      case 'gallery':
        return (
          <section id="gallery" className="px-6 py-16 sm:px-10">
            <div className="mx-auto max-w-5xl">
              <h2 className={`text-2xl sm:text-3xl ${styles.headingFont}`}>{data.heading}</h2>
              {data.subheading && (
                <p className="mt-2 text-sm text-neutral-600">{data.subheading}</p>
              )}
              {validImages.length > 0 ? (
                <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                  {validImages.map((imgId) => (
                    <img
                      key={imgId}
                      src={resolveImageUrl(imgId, publicSlug)}
                      alt={websiteName}
                      className="h-56 w-full rounded-xl border border-neutral-200 object-cover"
                    />
                  ))}
                </div>
              ) : (
                <div className="mt-6">
                  <ImagePlaceholder label="Gallery images" />
                </div>
              )}
            </div>
          </section>
        );

      case 'contact':
      case 'location':
        return (
          <section id={section.section_type} className={`px-6 py-16 sm:px-10 ${styles.mutedSection}`}>
            <div className="mx-auto max-w-5xl">
              <h2 className={`text-2xl sm:text-3xl ${styles.headingFont}`}>{data.heading}</h2>
              {data.subheading && (
                <p className="mt-2 text-sm text-neutral-600">{data.subheading}</p>
              )}
              <div className="mt-8 grid gap-4 sm:grid-cols-2">
                {(data.phone || business?.phone) && (
                  <div className={styles.card}>
                    <div className="flex items-center gap-2 text-xs font-medium uppercase tracking-wider text-neutral-500">
                      <Phone className="h-3.5 w-3.5" />
                      Phone
                    </div>
                    <p className="mt-2 text-sm font-medium text-neutral-900">
                      {data.phone || business?.phone}
                    </p>
                  </div>
                )}
                {(data.email || business?.email) && (
                  <div className={styles.card}>
                    <div className="flex items-center gap-2 text-xs font-medium uppercase tracking-wider text-neutral-500">
                      <Mail className="h-3.5 w-3.5" />
                      Email
                    </div>
                    <p className="mt-2 text-sm font-medium text-neutral-900">
                      {data.email || business?.email}
                    </p>
                  </div>
                )}
                {(data.address || business?.address) && (
                  <div className={styles.card}>
                    <div className="flex items-center gap-2 text-xs font-medium uppercase tracking-wider text-neutral-500">
                      <MapPin className="h-3.5 w-3.5" />
                      Address
                    </div>
                    <p className="mt-2 text-sm font-medium text-neutral-900">
                      {data.address || business?.address}
                    </p>
                  </div>
                )}
                {data.hours && (
                  <div className={styles.card}>
                    <div className="flex items-center gap-2 text-xs font-medium uppercase tracking-wider text-neutral-500">
                      <Clock className="h-3.5 w-3.5" />
                      Hours
                    </div>
                    <p className="mt-2 text-sm font-medium text-neutral-900">{data.hours}</p>
                  </div>
                )}
              </div>
              {!data.phone &&
                !business?.phone &&
                !data.email &&
                !business?.email &&
                !data.address &&
                !business?.address &&
                !data.hours && (
                  <p className="mt-6 rounded-lg border border-dashed border-neutral-300 bg-white px-4 py-5 text-sm text-neutral-500">
                    Contact details have not been verified yet. Confirm your phone, email, or address to display them here.
                  </p>
                )}
            </div>
          </section>
        );

      case 'footer':
        return (
          <footer className="border-t border-neutral-200 bg-white px-6 py-10 sm:px-10">
            <div className="mx-auto flex max-w-5xl flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
              <div>
                <p className="text-sm font-semibold text-neutral-900">{websiteName}</p>
                {data.body && <p className="mt-1 text-xs text-neutral-500">{data.body}</p>}
              </div>
              <p className="text-xs text-neutral-400">
                {business ? `${business.city}${business.country ? ', ' + business.country : ''}` : ''}
              </p>
            </div>
          </footer>
        );
    }
  };

  return (
    <div className={`min-h-full ${styles.wrapper}`}>
      <header className="border-b border-neutral-200 bg-white/90 px-6 py-4 backdrop-blur-xs sm:px-10">
        <div className="mx-auto flex max-w-5xl items-center justify-between">
          <span className="text-sm font-semibold tracking-tight">{websiteName}</span>
          <nav className="hidden items-center gap-5 text-xs font-medium text-neutral-600 sm:flex">
            {sections
              .filter((s) => !['hero', 'footer'].includes(s.section_type))
              .slice(0, 5)
              .map((s) => (
                <a key={s.id} href={`#${s.section_type}`} className="hover:text-neutral-950">
                  {s.section_title}
                </a>
              ))}
          </nav>
        </div>
      </header>

      {sections.map((section) => {
        const isSelected = activeSectionId === section.id;
        return (
          <div
            key={section.id}
            onClick={onSelectSection ? () => onSelectSection(section.id) : undefined}
            className={`${onSelectSection ? 'cursor-pointer transition' : ''} ${
              isSelected ? 'ring-2 ring-inset ring-neutral-900' : ''
            }`}
          >
            {renderSection(section)}
          </div>
        );
      })}
    </div>
  );
}
