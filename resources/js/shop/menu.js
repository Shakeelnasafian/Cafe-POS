import { rs } from '../lib/format';

/** The photos that stand for an item: its own, or for a deal the photos of what is inside. */
export const photosOf = (item) => (item.image ? [item.image] : (item.contents ?? []).map((c) => c.image).filter(Boolean));

export const priceOf = (item) => (item.variants?.length > 1 ? `from ${rs(Math.min(...item.variants.map((v) => v.price)))}` : rs(item.price ?? item.variants[0].price));

/** The menu item behind a line in the cart. */
export const itemOf = (line, menu) => (line.type === 'deal' ? menu.deals.find((d) => d.id === line.id) : menu.products.find((p) => p.variants.some((v) => v.id === line.id)));

export const telLink = (phone) => `tel:${phone.replace(/\s/g, '')}`;

export const clock = (t) => new Date(`2000-01-01T${t}`).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' }).replace(':00', '');

/** One extra on a line, so the customer can check the sum. */
export const extraText = (e) => `${e.name} x${e.quantity} (+${rs(e.price * e.quantity)})`;
