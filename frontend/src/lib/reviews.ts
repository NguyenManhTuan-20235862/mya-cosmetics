export type ReviewRow = {
  id: string;
  rating: number;
  content: string | null;
  admin_reply: string | null;
  created_at: string;
  author: string;
  /** Paths relative to the API base, e.g. products/{slug}/reviews/{id}/images/0. */
  images: string[];
};

/** Fired by the product detail page to open the review dialog in the reviews section. */
export const WRITE_REVIEW_EVENT = 'mya:write-review';

export function reviewImageUrl(path: string): string {
  return `${(process.env.NEXT_PUBLIC_API_URL ?? '').replace(/\/$/, '')}/${path}`;
}

export function firstReviewWithImages(rows: ReviewRow[]): ReviewRow | null {
  return rows.find(row => row.images.length > 0) ?? null;
}
