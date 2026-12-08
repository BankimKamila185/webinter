import { ArrowRight, CheckCircle2, FileText, Globe, ShieldCheck, Sparkles } from 'lucide-react';
import { Link } from 'react-router-dom';
import { Navbar } from '../components/Navbar';
import { useAuth } from '../context/AuthContext';

export function LandingPage() {
  const { user } = useAuth();

  return (
    <div className="min-h-screen bg-white text-neutral-900">
      <Navbar />

      <main>
        {/* Hero */}
        <section className="mx-auto max-w-5xl px-4 pt-20 pb-20 sm:px-6 sm:pt-28">
          <div className="inline-flex items-center gap-2 rounded-full border border-neutral-200 bg-neutral-50 px-3 py-1 text-xs font-medium text-neutral-700">
            <ShieldCheck className="h-3.5 w-3.5 text-neutral-900" />
            Fact-checked business website builder — zero invented claims
          </div>

          <h1 className="mt-6 max-w-3xl text-4xl font-semibold tracking-tight text-neutral-950 sm:text-5xl sm:leading-[1.1]">
            Turn what your business already has into a ready-to-publish website.
          </h1>

          <p className="mt-5 max-w-2xl text-base leading-relaxed text-neutral-600 sm:text-lg">
            Share your business name, city, public links, menus, PDFs, and photos. Our engine extracts and cross-checks every fact across sources, flags conflicts for your confirmation, and builds an editable site you can publish to a live URL.
          </p>

          <div className="mt-8 flex flex-wrap items-center gap-3">
            <Link
              to={user ? '/onboarding' : '/register'}
              className="inline-flex items-center gap-2 rounded-md bg-neutral-900 px-5 py-2.5 text-sm font-medium text-white transition hover:bg-neutral-800"
            >
              {user ? 'Create a Business Website' : 'Start Building Free'}
              <ArrowRight className="h-4 w-4" />
            </Link>
            <Link
              to={user ? '/dashboard' : '/login'}
              className="inline-flex items-center gap-2 rounded-md border border-neutral-200 bg-white px-5 py-2.5 text-sm font-medium text-neutral-800 transition hover:bg-neutral-50"
            >
              {user ? 'Open Dashboard' : 'Sign in to Dashboard'}
            </Link>
          </div>
        </section>

        {/* Workflow Bento */}
        <section className="border-t border-neutral-200 bg-neutral-50/60 py-20">
          <div className="mx-auto max-w-5xl px-4 sm:px-6">
            <div className="mb-10">
              <p className="text-xs font-medium uppercase tracking-wider text-neutral-500">
                How it works
              </p>
              <h2 className="mt-2 text-2xl font-semibold tracking-tight text-neutral-950">
                Built around source truth, not guesswork
              </h2>
            </div>

            <div className="grid gap-5 md:grid-cols-3">
              <div className="rounded-xl border border-neutral-200 bg-white p-6 shadow-xs">
                <div className="flex h-9 w-9 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-50">
                  <FileText className="h-4 w-4 text-neutral-800" />
                </div>
                <h3 className="mt-4 text-base font-semibold text-neutral-900">
                  1. Collect Sources & Files
                </h3>
                <p className="mt-2 text-sm leading-relaxed text-neutral-600">
                  Provide your business name, city, website, social links, PDF brochures, price lists, and real business photos.
                </p>
              </div>

              <div className="rounded-xl border border-neutral-200 bg-white p-6 shadow-xs">
                <div className="flex h-9 w-9 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-50">
                  <CheckCircle2 className="h-4 w-4 text-neutral-800" />
                </div>
                <h3 className="mt-4 text-base font-semibold text-neutral-900">
                  2. Verify & Resolve Conflicts
                </h3>
                <p className="mt-2 text-sm leading-relaxed text-neutral-600">
                  Disagreeing phone numbers, addresses, or duplicate business listings are surfaced side-by-side so you choose what is accurate.
                </p>
              </div>

              <div className="rounded-xl border border-neutral-200 bg-white p-6 shadow-xs">
                <div className="flex h-9 w-9 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-50">
                  <Sparkles className="h-4 w-4 text-neutral-800" />
                </div>
                <h3 className="mt-4 text-base font-semibold text-neutral-900">
                  3. Edit, Regenerate & Publish
                </h3>
                <p className="mt-2 text-sm leading-relaxed text-neutral-600">
                  Customize sections visually, regenerate any individual block with Gemini AI, switch themes, and publish to a clean public link.
                </p>
              </div>
            </div>
          </div>
        </section>

        {/* Golden Rule */}
        <section className="border-t border-neutral-200 py-16">
          <div className="mx-auto flex max-w-5xl flex-col items-start justify-between gap-6 px-4 sm:flex-row sm:items-center sm:px-6">
            <div>
              <h3 className="text-lg font-semibold text-neutral-950">
                The Golden Rule: Never invent business facts
              </h3>
              <p className="mt-1 max-w-xl text-sm text-neutral-600">
                Missing pricing, hours, or testimonials are never fabricated. Only owner-verified facts appear on your published site.
              </p>
            </div>
            <div className="flex items-center gap-2 rounded-lg border border-neutral-200 bg-neutral-50 px-4 py-2.5 text-sm font-medium text-neutral-800">
              <Globe className="h-4 w-4 text-neutral-700" />
              /sites/your-business-slug
            </div>
          </div>
        </section>
      </main>
    </div>
  );
}
