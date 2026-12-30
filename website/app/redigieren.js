/* Seite einer Abgabe: Was die Redaktion in der neuesten Version markiert, landet im Feld „Stelle im Text“. */
(() => {
  'use strict';
  const feld = document.getElementById('f-zitat');
  // Ältere Versionen stehen weiter unten auf der Seite, deshalb entscheidet die Nummer.
  const karten = [...document.querySelectorAll('[data-fassung]')].sort((a, b) => a.dataset.fassung - b.dataset.fassung);
  const neueste = karten.at(-1)?.querySelector('.fassung');
  if (!feld || !neueste) return;
  document.addEventListener('selectionchange', () => {
    const s = getSelection();
    if (!s.rangeCount || s.isCollapsed) return;
    const r = s.getRangeAt(0);
    if (!neueste.contains(r.commonAncestorContainer)) return;
    // Die Nummern der Kommentare stehen nicht im Text.
    const kopie = r.cloneContents();
    kopie.querySelectorAll('sup').forEach((x) => x.remove());
    const text = kopie.textContent.trim();
    if (text) feld.value = text.slice(0, 600);
  });
})();
