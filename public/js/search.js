/*
 * Campo de pesquisa padrão do sistema.
 *
 * Marcação esperada:
 *   <div class="search-input-wrap" [data-search-submit]>
 *     <i class="fas fa-search" aria-hidden="true"></i>
 *     <input type="search" class="search-input" ...>
 *     [<ul class="search-suggestions">…</ul>]
 *   </div>
 *
 * Comportamento comum:
 *   - botão "limpar" (×) aparece sempre que há texto;
 *   - Esc limpa o campo (se não houver sugestões abertas);
 *   - setas ↑/↓ percorrem as sugestões, quando existirem;
 *   - a tecla "/" leva o cursor ao primeiro campo de pesquisa da página.
 * Com data-search-submit, limpar também reenvia o formulário (buscas feitas
 * no servidor). Sem ele, limpar dispara "input" e a própria página atualiza.
 */
(function () {
    'use strict';

    const wraps = document.querySelectorAll('.search-input-wrap');
    if (!wraps.length) return;

    const suggestionsOpen = (wrap) => {
        const list = wrap.querySelector('.search-suggestions');
        return list && !list.hidden;
    };

    wraps.forEach((wrap) => {
        const input = wrap.querySelector('.search-input');
        if (!input) return;

        let clear = wrap.querySelector('.search-clear');
        if (!clear) {
            clear = document.createElement('button');
            clear.type = 'button';
            clear.className = 'search-clear';
            clear.title = 'Limpar pesquisa';
            clear.setAttribute('aria-label', 'Limpar pesquisa');
            clear.innerHTML = '<i class="fas fa-times" aria-hidden="true"></i>';
            input.after(clear);
        }

        const sync = () => wrap.classList.toggle('has-value', input.value.trim() !== '');

        const doClear = () => {
            const hadValue = input.value !== '';
            input.value = '';
            sync();
            input.focus();
            if (!hadValue) return;
            if (wrap.hasAttribute('data-search-submit') && input.form) {
                input.form.requestSubmit ? input.form.requestSubmit() : input.form.submit();
            } else {
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
        };

        clear.addEventListener('click', doClear);
        input.addEventListener('input', sync);
        // type="search" dispara "search" ao limpar pelo próprio navegador
        input.addEventListener('search', () => { if (input.value === '') doClear(); });

        input.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && input.value !== '' && !suggestionsOpen(wrap)) {
                event.preventDefault();
                doClear();
                return;
            }
            if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && suggestionsOpen(wrap)) {
                const items = wrap.querySelectorAll('.search-suggestions a.search-suggestion');
                if (!items.length) return;
                event.preventDefault();
                items[event.key === 'ArrowDown' ? 0 : items.length - 1].focus();
            }
        });

        // Navegação dentro da lista de sugestões
        const list = wrap.querySelector('.search-suggestions');
        if (list) {
            list.addEventListener('keydown', (event) => {
                if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp' && event.key !== 'Escape') return;
                const items = Array.from(list.querySelectorAll('a.search-suggestion'));
                const i = items.indexOf(document.activeElement);
                if (i === -1) return;
                event.preventDefault();
                if (event.key === 'Escape') { input.focus(); return; }
                const next = event.key === 'ArrowDown' ? i + 1 : i - 1;
                if (next < 0 || next >= items.length) input.focus();
                else items[next].focus();
            });
        }

        sync();
    });

    // Atalho "/" para pesquisar
    document.addEventListener('keydown', (event) => {
        if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) return;
        const t = event.target;
        if (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)) return;
        const first = document.querySelector('.search-input-wrap .search-input');
        if (!first || first.offsetParent === null) return;
        event.preventDefault();
        first.focus();
        first.select();
    });
})();
