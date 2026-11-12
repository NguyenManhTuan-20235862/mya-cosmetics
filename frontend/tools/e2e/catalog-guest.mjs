// Catalog tests exercise the real public catalog. Keep header bootstrap reads
// from consuming the separate per-IP storefront quota needed by checkout E2E.
export async function isolateCatalogGuest(page) {
  await page.route(url => ['/api/v1/cart', '/api/v1/customer/me'].includes(url.pathname), route => {
    const request = route.request();
    if (request.method() !== 'GET') return route.continue();

    const origin = request.headers().origin;
    const isCart = new URL(request.url()).pathname === '/api/v1/cart';
    return route.fulfill({
      status: 200,
      headers: origin ? {
        'Access-Control-Allow-Origin': origin,
        'Access-Control-Allow-Credentials': 'true',
      } : undefined,
      json: { data: isCart ? { entries: [], products: [], detailed: false } : null },
    });
  });
}
