export type PublicOffer = {
  code: string;
  type: 'percent' | 'fixed';
  value: string;
  max_discount: string | null;
  min_order: string;
  ends_at: string | null;
  per_user_limit: number;
};

export type PublicOffersResponse = {
  data: PublicOffer[];
  meta: {
    requires_account: true;
    requires_verified_email: boolean;
  };
};
