export const characterImageDialog = () => ({
    uploading: false,
    closeTimer: null,

    scheduleClose() {
        this.cancelClose();
        this.closeTimer = setTimeout(() => {
            this.closeTimer = null;

            if (this.$wire.showModal && !this.uploading) {
                this.$wire.closeModal();
            }
        }, 4000);
    },

    cancelClose() {
        if (this.closeTimer !== null) {
            clearTimeout(this.closeTimer);
            this.closeTimer = null;
        }
    },

    destroy() {
        this.cancelClose();
    },
});
