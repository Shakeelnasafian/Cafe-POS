import { nextTick, ref } from 'vue';

/** The bill being printed; App.vue draws it into #print-area. */
export const printing = ref(null);

const PAGES = { '58mm': '58mm auto', '80mm': '80mm auto', a6: 'A6', a5: 'A5', a4: 'A4' };

/** Uses the device's own print dialog, so USB, Bluetooth, Wi-Fi and A4 printers all work the same way. */
export async function printBill(sale, paper) {
    printing.value = { sale, paper };
    let style = document.getElementById('print-page');
    if (!style) {
        style = document.head.appendChild(document.createElement('style'));
        style.id = 'print-page';
    }
    style.textContent = `@page { size: ${PAGES[paper] ?? PAGES['80mm']}; margin: ${paper.endsWith('mm') ? '2mm' : '10mm'}; }`;
    await nextTick();
    // Wait for the logo, but print without it rather than not at all.
    await Promise.all([...document.querySelectorAll('#print-area img')].map((i) => i.decode().catch(() => {})));
    window.print();
}
