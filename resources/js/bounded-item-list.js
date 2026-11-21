// Measure complete rows rather than assuming equal heights: errors and mobile wrapping change card sizes.
export function visibleItemsHeight(items, visible, top) {
    if (items.length === 0) return null;
    const count = Math.max(1, Math.min(20, Math.floor(Number(visible)) || 5));
    const last = items[Math.min(items.length, count) - 1];
    return Math.max(0, Math.ceil(last.getBoundingClientRect().bottom - top));
}

export function boundedItemList(visible) {
    let resizeObserver;
    let mutationObserver;
    let destroyed = false;

    return {
        init() {
            this.$nextTick(() => {
                if (destroyed) return;
                if (typeof ResizeObserver !== 'undefined') {
                    resizeObserver = new ResizeObserver(() => this.measure());
                }
                if (typeof MutationObserver !== 'undefined') {
                    mutationObserver = new MutationObserver(() => this.observeItems());
                    mutationObserver.observe(this.$refs.items, { childList: true, subtree: true, characterData: true });
                }
                this.observeItems();
            });
        },
        observeItems() {
            resizeObserver?.disconnect();
            for (const item of this.$refs.items.children) {
                if (item.hasAttribute('data-scroll-item')) resizeObserver?.observe(item);
            }
            this.measure();
        },
        measure() {
            const list = this.$refs.items;
            const items = [...list.children].filter((item) => item.hasAttribute('data-scroll-item'));
            const top = list.getBoundingClientRect().top - list.scrollTop;
            const height = visibleItemsHeight(items, visible, top);
            if (height !== null) list.style.maxHeight = `${height}px`;
            else list.style.removeProperty('max-height');
        },
        destroy() {
            destroyed = true;
            resizeObserver?.disconnect();
            mutationObserver?.disconnect();
        },
    };
}
