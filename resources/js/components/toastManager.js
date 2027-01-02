export function toastManager(initialMessage = null) {
    return {
        toasts: [],
        seq: 0,
        init() {
            if (initialMessage) {
                this.add(initialMessage);
            }
        },
        add(detail) {
            const payload =
                typeof detail === "string"
                    ? { message: detail, type: "success" }
                    : detail || {};
            if (!payload.message) return;

            const id = ++this.seq;
            const duration = payload.duration || 3500;
            const item = {
                id,
                message: payload.message,
                type: payload.type || "success",
                visible: true,
            };

            this.toasts.push(item);

            setTimeout(() => {
                this.dismiss(id);
            }, duration);
        },
        dismiss(id) {
            const target = this.toasts.find((t) => t.id === id);
            if (!target || !target.visible) return;
            target.visible = false;
            setTimeout(() => {
                this.toasts = this.toasts.filter((t) => t.id !== id);
            }, 250);
        },
    };
}
