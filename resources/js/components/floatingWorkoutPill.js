export function floatingWorkoutPill(workoutId, startedAtTs, url) {
    const saved = JSON.parse(localStorage.getItem("wk_pill_pos") || "null");
    const initX = saved
        ? Math.min(Math.max(8, saved.x), window.innerWidth - 120)
        : Math.max(16, window.innerWidth - 130);
    const initY = saved
        ? Math.min(Math.max(8, saved.y), window.innerHeight - 70)
        : Math.max(80, window.innerHeight - 110);
    const stateKey = "wk_state_" + workoutId;

    const fmtShort = (sec) => {
        const m = Math.floor(sec / 60);
        const s = sec % 60;
        return String(m).padStart(2, "0") + ":" + String(s).padStart(2, "0");
    };

    return {
        x: initX,
        y: initY,
        dragging: false,
        moved: false,
        startX: 0,
        startY: 0,
        origX: 0,
        origY: 0,
        formatted: "00:00",
        subLabel: "",

        init() {
            const tick = () => {
                const now = Date.now();
                const sec = Math.max(0, Math.floor(now / 1000) - startedAtTs);
                const h = Math.floor(sec / 3600);
                const m = Math.floor((sec % 3600) / 60);
                const s = sec % 60;
                this.formatted =
                    h > 0
                        ? h +
                          ":" +
                          String(m).padStart(2, "0") +
                          ":" +
                          String(s).padStart(2, "0")
                        : String(m).padStart(2, "0") +
                          ":" +
                          String(s).padStart(2, "0");

                this.updateSubTimer(now);
            };
            tick();
            setInterval(tick, 1000);
        },

        updateSubTimer(now) {
            const state = JSON.parse(localStorage.getItem(stateKey) || "null");
            if (!state) {
                this.subLabel = "";
                return;
            }

            if (state.exTimer && state.exTimer.uid) {
                const t = state.exTimer;
                if (t.status === "paused" && t.remaining > 0) {
                    this.subLabel = "Пауза: " + fmtShort(t.remaining);
                    return;
                }
                if (t.status === "running") {
                    const left = Math.ceil((t.endsAt - now) / 1000);
                    if (left > 0) {
                        this.subLabel = "Подход: " + fmtShort(left);
                        return;
                    }
                    const item = (state.items || []).find(
                        (i) => i.uid === t.uid,
                    );
                    if (item && item.rest_seconds > 0) {
                        const restLeft = Math.ceil(
                            (t.endsAt + item.rest_seconds * 1000 - now) / 1000,
                        );
                        if (restLeft > 0) {
                            this.subLabel = "Отдых: " + fmtShort(restLeft);
                            return;
                        }
                    }
                }
            }

            if (state.restEndsAt) {
                const restLeft = Math.ceil((state.restEndsAt - now) / 1000);
                if (restLeft > 0) {
                    this.subLabel = "Отдых: " + fmtShort(restLeft);
                    return;
                }
            }

            this.subLabel = "";
        },

        onDown(e) {
            this.dragging = true;
            this.moved = false;
            this.startX = e.clientX;
            this.startY = e.clientY;
            this.origX = this.x;
            this.origY = this.y;
        },

        onMove(e) {
            if (!this.dragging) return;
            const dx = e.clientX - this.startX;
            const dy = e.clientY - this.startY;
            if (Math.abs(dx) > 5 || Math.abs(dy) > 5) this.moved = true;
            this.x = Math.min(
                Math.max(8, this.origX + dx),
                window.innerWidth - 115,
            );
            this.y = Math.min(
                Math.max(8, this.origY + dy),
                window.innerHeight - 60,
            );
        },

        onUp() {
            if (!this.dragging) return;
            this.dragging = false;
            localStorage.setItem(
                "wk_pill_pos",
                JSON.stringify({
                    x: this.x,
                    y: this.y,
                }),
            );
            if (!this.moved) {
                window.location.href = url;
            }
        },
    };
}
