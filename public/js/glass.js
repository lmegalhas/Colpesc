// Luz especular que acompanha o cursor sobre as superfícies de vidro.
// Define --mx/--my no elemento sob o ponteiro; o CSS desenha o brilho.
(() => {
    const fino = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
    const calmo = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (!fino || calmo) return;

    const SEL = '.stat-card, .search-bar-card, .card, .form-section, .form-card, .report-card,'
              + ' .sys-card, .perm-card, .sess-card, .pasta-card, .doc-card, .instrucoes,'
              + ' .chat-card, .index-header-count';
    let atual = null;
    let evento = null;
    let quadro = 0;

    const limpar = (el) => {
        if (!el) return;
        el.style.removeProperty('--mx');
        el.style.removeProperty('--my');
    };

    const atualizar = () => {
        quadro = 0;
        const alvo = evento.target instanceof Element ? evento.target.closest(SEL) : null;
        if (alvo !== atual) { limpar(atual); atual = alvo; }
        if (!alvo) return;
        const r = alvo.getBoundingClientRect();
        alvo.style.setProperty('--mx', (evento.clientX - r.left) + 'px');
        alvo.style.setProperty('--my', (evento.clientY - r.top) + 'px');
    };

    document.addEventListener('pointermove', (e) => {
        evento = e;
        if (!quadro) quadro = requestAnimationFrame(atualizar);
    }, { passive: true });

    document.documentElement.addEventListener('pointerleave', () => { limpar(atual); atual = null; });
})();
