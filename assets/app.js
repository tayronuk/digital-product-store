// Küçük etkileşimler. Satır içi betik yok (CSP: script-src 'self').
document.addEventListener('DOMContentLoaded', () => {
  // Anahtar kutusuna tıklayınca panoya kopyala
  document.querySelectorAll('[data-copy]').forEach((el) => {
    el.addEventListener('click', () => {
      navigator.clipboard?.writeText(el.textContent.trim()).then(() => {
        el.dataset.prev = el.dataset.prev || el.title;
        el.title = 'Kopyalandı';
      });
    });
  });

  // Onay isteyen formlar
  document.querySelectorAll('form[data-confirm]').forEach((f) => {
    f.addEventListener('submit', (ev) => {
      if (!window.confirm(f.dataset.confirm)) ev.preventDefault();
    });
  });

  // Çift gönderimi engelle
  document.querySelectorAll('form[data-once]').forEach((f) => {
    f.addEventListener('submit', () => {
      f.querySelectorAll('button[type=submit]').forEach((b) => { b.disabled = true; });
    });
  });

  // Yönetim: ürün formunda yeni fiyat satırı ekle
  const addTier = document.getElementById('add-tier');
  const tpl = document.getElementById('tier-template');
  if (addTier && tpl) {
    addTier.addEventListener('click', () => {
      document.getElementById('tier-rows').appendChild(tpl.content.cloneNode(true));
    });
  }
});
