const round2 = (n) => Math.round((n + Number.EPSILON) * 100) / 100;

export const unitPrice = (line) => round2(line.price + line.extras.reduce((sum, e) => sum + e.price * e.quantity, 0));

/** Same rule as SaleService::discount: whole rupees, never more than the bill. */
export function discountFor(subtotal, type, value) {
    const amount = type === 'percent' ? (subtotal * Math.min(value || 0, 100)) / 100 : type === 'fixed' ? value || 0 : 0;
    return Math.min(Math.floor(amount + 0.5 + 1e-9), subtotal);
}

export function totals(lines, discount = {}) {
    const subtotal = round2(lines.reduce((sum, l) => sum + round2(unitPrice(l) * l.quantity), 0));
    const amount = discountFor(subtotal, discount.type, discount.value);
    return { subtotal, discount: amount, total: round2(subtotal - amount) };
}

/** Lines with the same item, extras and flavours are one line with a higher quantity. */
export const lineKey = (l) => [l.type, l.id, ...l.extras.map((e) => `${e.id}x${e.quantity}`).sort(), ...(l.choices ?? []).map((c) => 'c' + [...c].sort((a, b) => a - b).join('+'))].join('|');

export function addLine(lines, line, quantity = 1) {
    const key = lineKey(line);
    const same = lines.find((l) => l.key === key);
    if (same) same.quantity += quantity;
    else lines.push({ ...line, key, quantity });
}

export function changeLine(lines, line, by) {
    line.quantity += by;
    if (line.quantity < 1) lines.splice(lines.indexOf(line), 1);
}

/** Bring a cart in line with the menu now. Returns the names of items that can no longer be sold. */
export function reprice(lines, menu) {
    const gone = [];
    for (const line of [...lines]) {
        const source = line.type === 'deal' ? menu.deals.find((d) => d.id === line.id) : menu.products.flatMap((p) => p.variants.map((v) => ({ ...v, extras: p.extras }))).find((v) => v.id === line.id);
        const choices = source?.choices ?? [];
        const fits = source
            && line.extras.every((e) => source.extras?.some((x) => x.id === e.id))
            && choices.length === (line.choices?.length ?? 0)
            && choices.every((c, i) => line.choices[i].length === c.quantity && line.choices[i].every((id) => c.options.some((o) => o.id === id)));
        if (!fits) {
            lines.splice(lines.indexOf(line), 1);
            gone.push(line.name);
            continue;
        }
        line.price = source.price;
        line.extras = line.extras.map((e) => ({ ...e, price: source.extras.find((x) => x.id === e.id).price }));
    }
    return gone;
}

export function readCart(name) {
    try {
        return JSON.parse(localStorage.getItem(name)) ?? [];
    } catch {
        return [];
    }
}

export const itemsPayload = (lines) => lines.map((l) => ({
    type: l.type,
    id: l.id,
    quantity: l.quantity,
    unit_price: unitPrice(l),
    choices: l.choices ?? [],
    extras: l.extras.map((e) => ({ id: e.id, quantity: e.quantity })),
}));

/** What the server needs to record the sale. */
export function toPayload(lines, details, user) {
    const { total } = totals(lines, { type: details.discount_type, value: details.discount_value });
    return {
        uuid: newUuid(),
        sold_at: new Date().toISOString(),
        cashier_id: user.id,
        expected_total: total,
        order_type: details.order_type,
        customer_name: details.customer_name || null,
        customer_phone: details.customer_phone || null,
        note: details.note || null,
        discount_type: details.discount_value > 0 ? details.discount_type : null,
        discount_value: details.discount_value || 0,
        payment_method: details.payment_method,
        payment_reference: details.payment_reference || null,
        amount_received: details.payment_method === 'cash' && details.amount_received ? details.amount_received : total,
        items: itemsPayload(lines),
    };
}

/** The bill to show when the server has not answered: same shape as the server's sale. */
export function localBill(lines, payload, ref, user) {
    const t = totals(lines, { type: payload.discount_type, value: payload.discount_value });
    return {
        uuid: payload.uuid, invoice_no: null, offline_ref: ref, status: 'completed', sold_at: payload.sold_at, cashier: user.name,
        subtotal: t.subtotal, discount_amount: t.discount, total: t.total, payment_method: payload.payment_method, order_type: payload.order_type,
        customer_name: payload.customer_name, customer_phone: payload.customer_phone, note: payload.note,
        amount_received: payload.amount_received, change_due: Math.max(0, round2(payload.amount_received - t.total)),
        items: lines.map((l) => ({ name: l.name, quantity: l.quantity, unit_price: unitPrice(l), line_total: round2(unitPrice(l) * l.quantity), extras: l.extras, contents: l.contents })),
    };
}

/** crypto.randomUUID only exists on https and localhost. */
export function newUuid() {
    if (crypto.randomUUID) return crypto.randomUUID();
    const b = crypto.getRandomValues(new Uint8Array(16));
    b[6] = (b[6] & 0x0f) | 0x40;
    b[8] = (b[8] & 0x3f) | 0x80;
    const h = Array.from(b, (n) => n.toString(16).padStart(2, '0')).join('');
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}
