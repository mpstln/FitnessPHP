export function floatingWorkoutPill(initialWorkout, statusUrl) {
    const saved = JSON.parse(localStorage.getItem("wk_pill_pos") || "null");
    const initX = saved
        ? Math.min(Math.max(8, saved.x), window.innerWidth - 120)
        : Math.max(16, window.innerWidth - 130);
    const initY = saved
        ? Math.min(Math.max(8, saved.y), window.innerHeight - 70)
        : Math.max(80, window.innerHeight - 110);

    const fmtShort = (sec) => {
        const m = Math.floor(sec / 60);
        const s = sec % 60;
        return String(m).padStart(2, "0") + ":" + String(s).padStart(2, "0");
    };

    return {
        active: initialWorkout || null,
        statusUrl,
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
                if (!this.active) return;
                const now = Date.now();
                const sec = Math.max(
                    0,
                    Math.floor(now / 1000) - this.active.started_at_ts,
                );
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

            if (this.statusUrl) {
                this.checkRemoteStatus();
                window.addEventListener("pageshow", () => {
                    this.checkRemoteStatus();
                });
                document.addEventListener("visibilitychange", () => {
                    if (document.visibilityState === "visible") {
                        this.checkRemoteStatus();
                    }
                });
                window.addEventListener("focus", () => {
                    this.checkRemoteStatus();
                });
                setInterval(() => {
                    if (document.visibilityState === "hidden") return;
                    this.checkRemoteStatus();
                }, 3000);
            }
        },
        async checkRemoteStatus() {
            try {
                const sep = this.statusUrl.includes("?") ? "&" : "?";
                const res = await fetch(
                    this.statusUrl + sep + "_t=" + Date.now(),
                    {
                        cache: "no-store",
                        headers: {
                            Accept: "application/json",
                            "Cache-Control": "no-cache",
                        },
                    },
                );
                if (!res.ok) return;
                const data = await res.json();
                const srv = data.active || null;

                if (srv && (!this.active || this.active.id !== srv.id)) {
                    this.active = srv;
                    window.dispatchEvent(
                        new CustomEvent("workout-started", { detail: srv }),
                    );
                    window.dispatchEvent(
                        new CustomEvent("toast", {
                            detail: `Начата тренировка: «${srv.title}»`,
                        }),
                    );
                } else if (!srv && this.active) {
                    this.active = null;
                    this.subLabel = "";
                    window.dispatchEvent(new CustomEvent("workout-stopped"));
                    window.dispatchEvent(
                        new CustomEvent("toast", {
                            detail: "Активная тренировка завершена или отменена",
                        }),
                    );
                }
            } catch (e) {}
        },
        updateSubTimer(now) {
            if (!this.active) {
                this.subLabel = "";
                return;
            }
            const stateKey = "wk_state_" + this.active.id;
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
            if (!this.moved && this.active?.url) {
                window.location.href = this.active.url;
            }
        },
    };
}
