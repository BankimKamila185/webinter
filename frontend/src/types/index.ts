export interface User {
  id: number;
  name: string;
  email: string;
  created_at?: string;
}

export type SourceType =
  | 'instagram'
  | 'facebook'
  | 'linkedin'
  | 'google_business'
  | 'website'
  | 'other_url'
  | 'web_search'
  | 'pdf'
  | 'image';

export type ProcessingStatus =
  | 'pending'
  | 'processed'
  | 'blocked_by_platform'
  | 'manual_input_required'
  | 'failed';

export interface Source {
  id: number;
  business_id: number;
  source_type: SourceType;
  source_url: string | null;
  file_path: string | null;
  original_filename?: string | null;
  mime_type?: string | null;
  file_size?: number | null;
  extracted_text?: string | null;
  processing_status: ProcessingStatus;
  status_message?: string | null;
  created_at: string;
  updated_at: string;
}

export type VerificationStatus = 'unverified' | 'verified' | 'conflicting' | 'rejected';

export interface ExtractedFact {
  id: number;
  business_id: number;
  source_id: number | null;
  fact_key: string;
  fact_value: string;
  extraction_method: string;
  verification_status: VerificationStatus;
  confidence: number;
  source?: Source | null;
  created_at: string;
  updated_at: string;
}

export interface ResearchCandidate {
  id: number;
  business_id: number;
  candidate_name: string;
  city: string | null;
  address: string | null;
  category: string | null;
  domain: string | null;
  source_url: string | null;
  snippet: string | null;
  match_score: number;
  selection_status: 'pending' | 'selected' | 'rejected';
}

export interface Business {
  id: number;
  user_id: number;
  business_name: string;
  city: string;
  state: string | null;
  country: string;
  category: string;
  description: string | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  sources?: Source[];
  facts?: ExtractedFact[];
  research_candidates?: ResearchCandidate[];
  websites?: Website[];
  created_at: string;
  updated_at: string;
}

export type WebsiteTheme = 'modern' | 'minimal' | 'professional' | 'elegant';
export type WebsiteStatus = 'draft' | 'published';

export type SectionType =
  | 'hero'
  | 'about'
  | 'services'
  | 'products'
  | 'menu'
  | 'gallery'
  | 'features'
  | 'contact'
  | 'location'
  | 'footer';

export interface WebsiteSection {
  id: number;
  website_id: number;
  section_type: SectionType;
  section_title: string;
  content_json: Record<string, unknown>;
  position: number;
  created_at: string;
  updated_at: string;
}

export interface WebsiteVersion {
  id: number;
  website_id: number;
  version_number: number;
  snapshot_json: Record<string, unknown>;
  created_at: string;
}

export interface Website {
  id: number;
  business_id: number;
  website_name: string;
  slug: string;
  theme: WebsiteTheme;
  status: WebsiteStatus;
  published_at: string | null;
  business?: Business;
  sections?: WebsiteSection[];
  versions?: WebsiteVersion[];
  created_at: string;
  updated_at: string;
}
