import app from 'flarum/forum/app';

export type Limit = {
  tagId: number;
  tagIds: number[];
  tagName: string;
  max: number;
  periodHours: number;
  used: number;
  nextAt: string | null;
  credits: number;
  pass: boolean;
};

/** Where the signed-in member stands in each limited tag, from GET /api/pacer-allowances. */
export default class Allowances {
  limits: Limit[] = [];
  storeUrl: string | null = null;

  load(): void {
    app
      .request<{ data: { attributes: { limits: Limit[]; storeUrl: string | null } } }>({
        method: 'GET',
        url: app.forum.attribute<string>('apiUrl') + '/pacer-allowances',
      })
      .then((response) => {
        this.limits = response.data.attributes.limits;
        this.storeUrl = response.data.attributes.storeUrl;
      })
      .catch(() => {
        /* app.request already showed the alert; the server still enforces the limit */
      });
  }

  /** The limits covering any of these tags. */
  for(tagIds: number[]): Limit[] {
    return this.limits.filter((limit) => limit.tagIds.some((id) => tagIds.includes(id)));
  }
}
