(function() {
  function el(tag, attrs, children) {
    const e = document.createElement(tag);
    if (attrs) { Object.entries(attrs).forEach(([k, v]) => e.setAttribute(k, v)); }
    (children || []).forEach(c => e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c));
    return e;
  }

  async function doSearch(params, containerDiv) {
    containerDiv.innerHTML = CIVITI_BE.i18n ? CIVITI_BE.i18n.loading : 'Ricerca in corso...';
    
    try {
      const res = await fetch(CIVITI_BE.api_url + 'search?' + params.toString());
      const json = await res.json();

      if (!json.success || !json.results.length) { 
        containerDiv.textContent = json.message || 'Nessun risultato trovato per queste date.'; 
        return; 
      }

      containerDiv.innerHTML = '';
      json.results.forEach(item => {
        // Salviamo gli upsell nel bottone sotto forma di JSON stringificato (data-upsells)
        const upsellData = item.upsells && item.upsells.length ? JSON.stringify(item.upsells) : '[]';

        const card = el('div', { class: 'civiti-card' }, [
          el('div', null, [
            el('h4', null, [item.title]),
            el('div', { class: 'meta' }, [item.structure + ' — ' + item.type.toUpperCase()]),
            el('div', { class: 'meta' }, [item.price_from])
          ]),
          el('button', { 
            class: 'civiti-book-btn btn', 
            'data-id': item.id, 
            'data-type': item.type,
            'data-upsells': upsellData 
          }, ['Prenota'])
        ]);
        containerDiv.appendChild(card);
      });

      // Gestione del Click su "Prenota"
      containerDiv.querySelectorAll('.civiti-book-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          const upsells = JSON.parse(btn.getAttribute('data-upsells') || '[]');
          
          if (upsells.length > 0) {
            // Se ci sono prodotti correlati, apriamo il popup!
            showUpsellModal(btn, params, upsells);
          } else {
            // Se non ce ne sono, procediamo all'acquisto diretto
            book(btn, params, []);
          }
        });
      });

    } catch (error) {
      containerDiv.textContent = 'Errore di connessione al server.';
    }
  }

  // --- LOGICA DEL POPUP UPSELL ---
  function showUpsellModal(btn, params, upsells) {
    // Rimuoviamo eventuali vecchi modali per sicurezza
    const oldModal = document.querySelector('.civiti-modal-overlay');
    if (oldModal) oldModal.remove();

    // Creiamo la lista delle opzioni (checkboxes)
    const upsellItems = upsells.map(up => {
      const checkbox = el('input', { type: 'checkbox', value: up.id, id: 'up_' + up.id });
      return el('label', { class: 'civiti-upsell-item', for: 'up_' + up.id }, [
        checkbox,
        el('div', { class: 'civiti-upsell-info' }, [
          el('strong', null, [up.title]),
          el('span', null, ['+ € ' + up.price.toFixed(2)])
        ])
      ]);
    });

    const btnSkip = el('button', { class: 'civiti-btn-outline' }, ['Salta']);
    const btnConfirm = el('button', { class: 'civiti-btn-primary' }, ['Procedi al Checkout']);

    // Creazione della struttura HTML del Modal
    const modal = el('div', { class: 'civiti-modal-overlay' }, [
      el('div', { class: 'civiti-modal' }, [
        el('h3', null, ['Rendi perfetto il tuo soggiorno']),
        el('p', null, ['Aggiungi queste esperienze esclusive alla tua prenotazione:']),
        el('div', { class: 'civiti-upsell-list' }, upsellItems),
        el('div', { class: 'civiti-modal-actions' }, [btnSkip, btnConfirm])
      ])
    ]);

    document.body.appendChild(modal);

    // Animazione di entrata
    setTimeout(() => modal.classList.add('active'), 10);

    // Funzione per chiudere il popup
    const closeModal = () => {
      modal.classList.remove('active');
      setTimeout(() => modal.remove(), 300);
    };

    // Azioni dei pulsanti
    btnSkip.addEventListener('click', () => {
      closeModal();
      book(btn, params, []); // Checkout senza upsell
    });

    btnConfirm.addEventListener('click', () => {
      // Troviamo tutte le caselle di spunta selezionate e prendiamo l'ID
      const selectedInputs = modal.querySelectorAll('input[type="checkbox"]:checked');
      const selectedUpsells = Array.from(selectedInputs).map(input => parseInt(input.value, 10));
      
      closeModal();
      book(btn, params, selectedUpsells); // Checkout con Upsell scelti!
    });
  }

  // --- LOGICA DI ACQUISTO CON UPSELL INCLUSI ---
  async function book(btn, params, selectedUpsellsArray) {
    btn.disabled = true;
    const originalText = btn.textContent;
    btn.textContent = 'Attendere...';

    const payload = {
      product_id: parseInt(btn.dataset.id, 10),
      product_type: btn.dataset.type,
      structure_id: params.get('structure_id') || '',
      start_date: params.get('start_date') || null,
      end_date: params.get('end_date') || null,
      adults: parseInt(params.get('adults') || '2', 10),
      children: parseInt(params.get('children') || '0', 10),
      qty: 1,
      upsells: selectedUpsellsArray // MANDIAMO GLI UPSELL ALL'API!
    };

    try {
      const res = await fetch(CIVITI_BE.api_url + 'create-order', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': CIVITI_BE.nonce },
        body: JSON.stringify(payload)
      });
      const json = await res.json();
      
      if (json.success && json.checkout_url) {
        window.location.href = json.checkout_url;
      } else {
        alert(json.message || 'Errore durante la creazione dell’ordine.');
        btn.disabled = false; btn.textContent = originalText;
      }
    } catch (error) {
      alert('Si è verificato un errore critico.');
      btn.disabled = false; btn.textContent = originalText;
    }
  }

  // --- GESTIONE DEI FORM DI RICERCA ---
  document.querySelectorAll('.civiti-form').forEach(form => {
    form.addEventListener('submit', (e) => {
      e.preventDefault();
      const resultsUrl = form.getAttribute('data-results-url');
      const data = new FormData(form);
      const params = new URLSearchParams();
      ['structure_id', 'product_type', 'start_date', 'end_date', 'adults', 'children'].forEach(k => {
        const v = data.get(k);
        if (v !== null && v !== '') params.append(k, v);
      });

      if (resultsUrl && resultsUrl.trim() !== '') {
        const sep = resultsUrl.includes('?') ? '&' : '?';
        window.location.href = resultsUrl + sep + params.toString();
      } else {
        const submitBtn = form.querySelector('button[type="submit"]');
        const originalBtnText = submitBtn.textContent;
        submitBtn.disabled = true; submitBtn.textContent = 'Attendere...';
        
        const widgetContainer = form.closest('.civiti-widget');
        const resultsContainer = widgetContainer.querySelector('.civiti-results');
        
        if (resultsContainer) {
            doSearch(params, resultsContainer).finally(() => {
              submitBtn.disabled = false; submitBtn.textContent = originalBtnText;
            });
        }
      }
    });
  });

  // --- AUTO-AVVIO SULLA PAGINA "RISULTATI" ---
  const standaloneResults = document.getElementById('civiti-standalone-results');
  if (standaloneResults) {
    const params = new URLSearchParams(window.location.search);
    if (params.has('start_date') && params.has('end_date')) {
      doSearch(params, standaloneResults);
    } else {
      standaloneResults.innerHTML = '<p>Seleziona le date per visualizzare le disponibilità.</p>';
    }
  }

})();