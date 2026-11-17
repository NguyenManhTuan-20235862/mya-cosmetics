/** Fewer approved reviews than this are counted but not averaged: one 1-star review would swing the score too far. */
export const MIN_RATINGS_FOR_SCORE = 3;

export type RatingSummary = {
  count: number;
  average: number;
  /** Approved reviews per star, keys "1" to "5". */
  distribution: Record<string, number>;
};

export type RatingDisplay =
  | { kind: 'none' }
  | { kind: 'few'; count: number }
  | { kind: 'score'; count: number; average: number; label: string };

/** Vietnamese decimal comma, one digit: 4.25 becomes "4,3". */
export function formatRating(average: number): string {
  return (Math.round(average * 10) / 10).toFixed(1).replace('.', ',');
}

export function ratingDisplay(average: number | null | undefined, count: number | null | undefined): RatingDisplay {
  const total = Number.isFinite(count) ? Math.max(0, Math.trunc(count as number)) : 0;
  if (total === 0) return { kind: 'none' };
  if (total < MIN_RATINGS_FOR_SCORE || !Number.isFinite(average)) return { kind: 'few', count: total };
  const value = Math.min(5, Math.max(0, average as number));
  return { kind: 'score', count: total, average: value, label: formatRating(value) };
}
