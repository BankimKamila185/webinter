import { Check, ChevronLeft, ChevronRight, FileText, Globe, Upload, X } from 'lucide-react';
import { type ChangeEvent, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Navbar } from '../components/Navbar';
import { api, ensureCsrfCookie, extractApiError } from '../lib/api';
import type { Business } from '../types';

const CATEGORIES = [
  'Restaurant & Cafe',
  'Clothing & Boutique',
  'Consulting & Professional Services',
  'Salon & Wellness',
  'Healthcare & Clinic',
  'Home & Repair Services',
  'Retail Store',
  'Education & Coaching',
];

const STEPS = ['Business Details', 'Online Sources', 'Upload Documents', 'Review Information'];

export function OnboardingWizardPage() {
  const navigate = useNavigate();
  const [step, setStep] = useState(0);
  const [submitting, setSubmitting] = useState(false);
  const [uploadProgress, setUploadProgress] = useState<number>(0);
  const [error, setError] = useState<string | null>(null);

  // Step 1
  const [businessName, setBusinessName] = useState('');
  const [city, setCity] = useState('');
  const [stateName, setStateName] = useState('');
  const [country, setCountry] = useState('India');
  const [category, setCategory] = useState(CATEGORIES[0]);
  const [description, setDescription] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [address, setAddress] = useState('');

  // Step 2
  const [instagramUrl, setInstagramUrl] = useState('');
  const [facebookUrl, setFacebookUrl] = useState('');
  const [linkedinUrl, setLinkedinUrl] = useState('');
  const [googleBusinessUrl, setGoogleBusinessUrl] = useState('');
  const [websiteUrl, setWebsiteUrl] = useState('');
  const [otherUrl, setOtherUrl] = useState('');

  // Step 3
  const [files, setFiles] = useState<File[]>([]);

  const handleFileChange = (e: ChangeEvent<HTMLInputElement>) => {
    setError(null);
    const selected = Array.from(e.target.files ?? []);
    const valid: File[] = [];
    for (const file of selected) {
      const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
      if (!['pdf', 'jpg', 'jpeg', 'png', 'webp'].includes(ext)) {
        setError(`Unsupported file "${file.name}". Allowed: PDF, JPG, JPEG, PNG, WEBP.`);
        continue;
      }
      if (file.size > 10 * 1024 * 1024) {
        setError(`"${file.name}" exceeds the 10 MB size limit.`);
        continue;
      }
      valid.push(file);
    }
    setFiles((prev) => [...prev, ...valid]);
    e.target.value = '';
  };

  const removeFile = (idx: number) => {
    setFiles((prev) => prev.filter((_, i) => i !== idx));
  };

  const nextStep = () => {
    setError(null);
    if (step === 0) {
      if (!businessName.trim() || !city.trim() || !category.trim()) {
        setError('Business name, city, and category are required.');
        return;
      }
    }
    setStep((s) => Math.min(s + 1, STEPS.length - 1));
  };

  const handleSubmitAll = async () => {
    setError(null);
    setSubmitting(true);
    setUploadProgress(0);

    try {
      await ensureCsrfCookie();
      const { data } = await api.post<{ business: Business }>('/businesses', {
        business_name: businessName.trim(),
        city: city.trim(),
        state: stateName.trim() || null,
        country: country.trim() || 'India',
        category: category.trim(),
        description: description.trim() || null,
        phone: phone.trim() || null,
        email: email.trim() || null,
        address: address.trim() || null,
      });

      const businessId = data.business.id;

      const links = [
        { source_type: 'instagram', source_url: instagramUrl.trim() },
        { source_type: 'facebook', source_url: facebookUrl.trim() },
        { source_type: 'linkedin', source_url: linkedinUrl.trim() },
        { source_type: 'google_business', source_url: googleBusinessUrl.trim() },
        { source_type: 'website', source_url: websiteUrl.trim() },
        { source_type: 'other_url', source_url: otherUrl.trim() },
      ].filter((l) => l.source_url !== '');

      if (links.length > 0 || files.length > 0) {
        const formData = new FormData();
        links.forEach((link, idx) => {
          formData.append(`links[${idx}][source_type]`, link.source_type);
          formData.append(`links[${idx}][source_url]`, link.source_url);
        });
        files.forEach((file) => {
          formData.append('files[]', file);
        });

        await api.post(`/businesses/${businessId}/sources`, formData, {
          headers: { 'Content-Type': 'multipart/form-data' },
          onUploadProgress: (evt) => {
            if (evt.total) {
              setUploadProgress(Math.round((evt.loaded / evt.total) * 100));
            }
          },
        });
      }

      navigate(`/businesses/${businessId}/research`);
    } catch (err) {
      setError(extractApiError(err, 'Could not save business information.'));
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="min-h-screen bg-neutral-50">
      <Navbar />
      <main className="mx-auto max-w-3xl px-4 py-10 sm:px-6">
        <div className="mb-8">
          <h1 className="text-2xl font-semibold tracking-tight text-neutral-950">
            Create business website
          </h1>
          <p className="mt-1 text-sm text-neutral-600">
            Share what your business already has. We will verify facts across sources before building.
          </p>
        </div>

        {/* Stepper */}
        <div className="mb-8 grid grid-cols-2 gap-2 sm:grid-cols-4">
          {STEPS.map((label, idx) => {
            const done = idx < step;
            const current = idx === step;
            return (
              <button
                key={label}
                type="button"
                onClick={() => idx < step && setStep(idx)}
                className={`flex items-center gap-2 rounded-lg border px-3 py-2 text-left text-xs font-medium transition ${
                  current
                    ? 'border-neutral-900 bg-white text-neutral-950 shadow-xs'
                    : done
                      ? 'border-neutral-200 bg-white text-neutral-700 hover:border-neutral-300'
                      : 'border-neutral-200 bg-neutral-100/60 text-neutral-400'
                }`}
              >
                <span
                  className={`flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] ${
                    done
                      ? 'bg-emerald-600 text-white'
                      : current
                        ? 'bg-neutral-900 text-white'
                        : 'bg-neutral-200 text-neutral-500'
                  }`}
                >
                  {done ? <Check className="h-3 w-3" /> : idx + 1}
                </span>
                <span className="truncate">{label}</span>
              </button>
            );
          })}
        </div>

        {error && (
          <div className="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            {error}
          </div>
        )}

        <div className="rounded-xl border border-neutral-200 bg-white p-6 shadow-xs sm:p-8">
          {step === 0 && (
            <div className="space-y-4">
              <h2 className="text-base font-semibold text-neutral-950">Step 1: Business Details</h2>
              <div className="grid gap-4 sm:grid-cols-2">
                <div className="sm:col-span-2">
                  <label className="block text-sm font-medium text-neutral-800">
                    Business name <span className="text-red-500">*</span>
                  </label>
                  <input
                    type="text"
                    required
                    value={businessName}
                    onChange={(e) => setBusinessName(e.target.value)}
                    placeholder="e.g., Bombay Coffee House"
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-sm font-medium text-neutral-800">
                    City <span className="text-red-500">*</span>
                  </label>
                  <input
                    type="text"
                    required
                    value={city}
                    onChange={(e) => setCity(e.target.value)}
                    placeholder="e.g., Mumbai"
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-sm font-medium text-neutral-800">State</label>
                  <input
                    type="text"
                    value={stateName}
                    onChange={(e) => setStateName(e.target.value)}
                    placeholder="e.g., Maharashtra"
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-sm font-medium text-neutral-800">Country</label>
                  <input
                    type="text"
                    value={country}
                    onChange={(e) => setCountry(e.target.value)}
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-sm font-medium text-neutral-800">
                    Business category <span className="text-red-500">*</span>
                  </label>
                  <select
                    value={category}
                    onChange={(e) => setCategory(e.target.value)}
                    className="mt-1 w-full rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  >
                    {CATEGORIES.map((c) => (
                      <option key={c} value={c}>
                        {c}
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block text-sm font-medium text-neutral-800">Phone (optional)</label>
                  <input
                    type="text"
                    value={phone}
                    onChange={(e) => setPhone(e.target.value)}
                    placeholder="+91 98200 00000"
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-sm font-medium text-neutral-800">Email (optional)</label>
                  <input
                    type="email"
                    value={email}
                    onChange={(e) => setEmail(e.target.value)}
                    placeholder="hello@yourbusiness.in"
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
                <div className="sm:col-span-2">
                  <label className="block text-sm font-medium text-neutral-800">
                    Street address (optional)
                  </label>
                  <input
                    type="text"
                    value={address}
                    onChange={(e) => setAddress(e.target.value)}
                    placeholder="Shop 4, Malad West, Mumbai"
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
                <div className="sm:col-span-2">
                  <label className="block text-sm font-medium text-neutral-800">
                    Short description (optional)
                  </label>
                  <textarea
                    rows={3}
                    value={description}
                    onChange={(e) => setDescription(e.target.value)}
                    placeholder="Describe what your business offers in your own words."
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
              </div>
            </div>
          )}

          {step === 1 && (
            <div className="space-y-4">
              <div className="flex items-start gap-3">
                <Globe className="mt-0.5 h-5 w-5 text-neutral-700" />
                <div>
                  <h2 className="text-base font-semibold text-neutral-950">Step 2: Online Sources</h2>
                  <p className="text-xs text-neutral-600">
                    All links are optional. Note: social platforms that block automated reading will be flagged cleanly for manual confirmation.
                  </p>
                </div>
              </div>
              <div className="grid gap-4 pt-2 sm:grid-cols-2">
                <div>
                  <label className="block text-xs font-medium text-neutral-700">Existing Website URL</label>
                  <input
                    type="url"
                    value={websiteUrl}
                    onChange={(e) => setWebsiteUrl(e.target.value)}
                    placeholder="https://yourbusiness.com"
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-neutral-700">Google Business Profile URL</label>
                  <input
                    type="url"
                    value={googleBusinessUrl}
                    onChange={(e) => setGoogleBusinessUrl(e.target.value)}
                    placeholder="https://maps.google.com/..."
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-neutral-700">Instagram URL</label>
                  <input
                    type="url"
                    value={instagramUrl}
                    onChange={(e) => setInstagramUrl(e.target.value)}
                    placeholder="https://instagram.com/yourhandle"
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-neutral-700">Facebook URL</label>
                  <input
                    type="url"
                    value={facebookUrl}
                    onChange={(e) => setFacebookUrl(e.target.value)}
                    placeholder="https://facebook.com/yourpage"
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-neutral-700">LinkedIn URL</label>
                  <input
                    type="url"
                    value={linkedinUrl}
                    onChange={(e) => setLinkedinUrl(e.target.value)}
                    placeholder="https://linkedin.com/company/..."
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
                <div>
                  <label className="block text-xs font-medium text-neutral-700">Other Source URL</label>
                  <input
                    type="url"
                    value={otherUrl}
                    onChange={(e) => setOtherUrl(e.target.value)}
                    placeholder="https://directory.example.com/..."
                    className="mt-1 w-full rounded-md border border-neutral-300 px-3 py-2 text-sm focus:border-neutral-900 focus:outline-none"
                  />
                </div>
              </div>
            </div>
          )}

          {step === 2 && (
            <div className="space-y-4">
              <div className="flex items-start gap-3">
                <Upload className="mt-0.5 h-5 w-5 text-neutral-700" />
                <div>
                  <h2 className="text-base font-semibold text-neutral-950">
                    Step 3: Upload Documents & Photos
                  </h2>
                  <p className="text-xs text-neutral-600">
                    Upload PDFs (menus, brochures, price lists) or photos (JPG, JPEG, PNG, WEBP). Max 10 MB per file.
                  </p>
                </div>
              </div>

              <label className="flex cursor-pointer flex-col items-center justify-center rounded-xl border border-dashed border-neutral-300 bg-neutral-50 px-6 py-10 text-center transition hover:border-neutral-400">
                <Upload className="h-6 w-6 text-neutral-500" />
                <span className="mt-2 text-sm font-medium text-neutral-800">
                  Choose PDFs or business photos
                </span>
                <span className="mt-1 text-xs text-neutral-500">
                  Multiple files supported · PDF, JPG, JPEG, PNG, WEBP
                </span>
                <input
                  type="file"
                  multiple
                  accept=".pdf,.jpg,.jpeg,.png,.webp"
                  onChange={handleFileChange}
                  className="hidden"
                />
              </label>

              {files.length > 0 && (
                <ul className="divide-y divide-neutral-200 rounded-lg border border-neutral-200">
                  {files.map((file, idx) => (
                    <li
                      key={`${file.name}-${idx}`}
                      className="flex items-center justify-between px-4 py-2.5 text-sm"
                    >
                      <div className="flex items-center gap-2.5 truncate">
                        <FileText className="h-4 w-4 shrink-0 text-neutral-500" />
                        <span className="truncate font-medium text-neutral-800">{file.name}</span>
                        <span className="text-xs text-neutral-400">
                          ({Math.ceil(file.size / 1024)} KB)
                        </span>
                      </div>
                      <button
                        type="button"
                        onClick={() => removeFile(idx)}
                        className="rounded p-1 text-neutral-400 hover:bg-neutral-100 hover:text-neutral-700"
                        aria-label="Remove file"
                      >
                        <X className="h-4 w-4" />
                      </button>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          )}

          {step === 3 && (
            <div className="space-y-5">
              <h2 className="text-base font-semibold text-neutral-950">Step 4: Review Information</h2>
              <div className="grid gap-3 rounded-lg border border-neutral-200 bg-neutral-50/70 p-4 text-sm sm:grid-cols-2">
                <div>
                  <span className="text-xs text-neutral-500">Business Name</span>
                  <p className="font-medium text-neutral-900">{businessName}</p>
                </div>
                <div>
                  <span className="text-xs text-neutral-500">Location</span>
                  <p className="font-medium text-neutral-900">
                    {[city, stateName, country].filter(Boolean).join(', ')}
                  </p>
                </div>
                <div>
                  <span className="text-xs text-neutral-500">Category</span>
                  <p className="font-medium text-neutral-900">{category}</p>
                </div>
                <div>
                  <span className="text-xs text-neutral-500">Contact</span>
                  <p className="font-medium text-neutral-900">
                    {[phone, email].filter(Boolean).join(' · ') || 'Not provided yet'}
                  </p>
                </div>
                <div className="sm:col-span-2">
                  <span className="text-xs text-neutral-500">Uploaded Files</span>
                  <p className="font-medium text-neutral-900">
                    {files.length > 0 ? files.map((f) => f.name).join(', ') : 'None'}
                  </p>
                </div>
              </div>

              {submitting && uploadProgress > 0 && uploadProgress < 100 && (
                <div>
                  <div className="flex justify-between text-xs text-neutral-600">
                    <span>Uploading files...</span>
                    <span>{uploadProgress}%</span>
                  </div>
                  <div className="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-neutral-200">
                    <div
                      className="h-full bg-neutral-900 transition-all"
                      style={{ width: `${uploadProgress}%` }}
                    />
                  </div>
                </div>
              )}
            </div>
          )}

          {/* Footer Controls */}
          <div className="mt-8 flex items-center justify-between border-t border-neutral-200 pt-5">
            <button
              type="button"
              disabled={step === 0 || submitting}
              onClick={() => setStep((s) => Math.max(0, s - 1))}
              className="inline-flex items-center gap-1.5 rounded-md border border-neutral-200 px-4 py-2 text-sm font-medium text-neutral-700 hover:bg-neutral-50 disabled:opacity-40"
            >
              <ChevronLeft className="h-4 w-4" />
              Back
            </button>

            {step < STEPS.length - 1 ? (
              <button
                type="button"
                onClick={nextStep}
                className="inline-flex items-center gap-1.5 rounded-md bg-neutral-900 px-5 py-2 text-sm font-medium text-white hover:bg-neutral-800"
              >
                Continue
                <ChevronRight className="h-4 w-4" />
              </button>
            ) : (
              <button
                type="button"
                disabled={submitting}
                onClick={() => void handleSubmitAll()}
                className="inline-flex items-center gap-2 rounded-md bg-neutral-900 px-5 py-2 text-sm font-medium text-white hover:bg-neutral-800 disabled:opacity-60"
              >
                {submitting ? 'Saving & Extracting...' : 'Continue to Research & Verification'}
                <ChevronRight className="h-4 w-4" />
              </button>
            )}
          </div>
        </div>
      </main>
    </div>
  );
}
