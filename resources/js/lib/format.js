const whole = new Intl.NumberFormat('en-PK', { maximumFractionDigits: 0 });
const exact = new Intl.NumberFormat('en-PK', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const small = new Intl.NumberFormat('en-PK', { maximumFractionDigits: 3 });

// Bills show the shop's time whatever the device is set to. Matches APP_TIMEZONE on the server.
const SHOP_ZONE = 'Asia/Karachi';

/** Paisa are shown only when there are some. */
export const amount = (n) => (Number.isInteger(Math.round(n * 100) / 100) ? whole : exact).format(n ?? 0);
export const rs = (n) => (n < 0 ? '-' : '') + 'Rs ' + amount(Math.abs(n ?? 0));
export const number = (n) => small.format(n ?? 0);
export const dateTime = (v) => (v ? new Date(v).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', hour12: true, timeZone: SHOP_ZONE }) : '');
export const clockTime = (v) => new Date(v).toLocaleString('en-GB', { hour: 'numeric', minute: '2-digit', hour12: true, timeZone: SHOP_ZONE });
export const date = (v) => (v ? new Date(v.length === 10 ? v + 'T00:00' : v).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '');
export const isoDate = (d = new Date()) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
export const words = (s) => (s ? s[0].toUpperCase() + s.slice(1).replaceAll('_', ' ') : '');

export const PAYMENTS = { cash: 'Cash', card: 'Card', easypaisa: 'Easypaisa', jazzcash: 'JazzCash', bank: 'Bank transfer', other: 'Other' };
export const ORDER_TYPES = { takeaway: 'Takeaway', dine_in: 'Dine in', delivery: 'Delivery' };
export const ROLES = { admin: 'Admin', manager: 'Manager', cashier: 'Cashier', inventory_manager: 'Inventory manager' };
export const UNITS = { kg: 'KG', g: 'Grams', litre: 'Litres', ml: 'ML', piece: 'Pieces', bottle: 'Bottles' };
export const STOCK_CATEGORIES = { ingredient: 'Ingredient', chicken: 'Chicken', beverage: 'Beverage', packaging: 'Packaging', other: 'Other' };

/** "2 Soft Drinks (1 Liter)". Only for words that take a plain s; names such as Fried Chicken and Hot Wings stay as they are. */
export const counted = ({ quantity, name }) => `${quantity} ${quantity > 1 ? name.replace(/\b(Drink|Pizza|Burger|Roll|Wrap)(?=$| \()/, '$1s') : name}`;
