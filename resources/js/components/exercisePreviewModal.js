export function exercisePreviewModal() {
    return {
        open: false,
        loading: false,
        editMode: false,
        menuOpen: false,
        savingEdit: false,
        toastMessage: "",
        active: null,
        editForm: {
            name_ru: "",
            name_en: "",
            short_name_ru: "",
            primary_muscle: "chest",
            secondary_muscles: [],
            equipment: "barbell",
            gif_url: "",
            video_url: "",
            images_text: "",
            instructions_text: "",
        },
        routineModalOpen: false,
        addingToRoutine: false,
        routines: [],
        routinesLoaded: false,
        gender:
            localStorage.getItem("body_gender") ||
            document.body.dataset.gender ||
            "male",
        bodyPaths: null,

        showToast(msg) {
            window.dispatchEvent(new CustomEvent("toast", { detail: msg }));
        },

        async ensureBodyPaths() {
            if (this.bodyPaths) return;
            const res = await fetch("/data/body-paths.json");
            this.bodyPaths = await res.json();
        },
        setGender(g) {
            this.gender = g;
            localStorage.setItem("body_gender", g);
        },
        async show(detail) {
            if (!detail || !detail.id) return;
            const type = detail.type || "base";
            this.open = true;
            this.loading = true;
            this.editMode = !!detail.edit;
            this.menuOpen = false;
            this.active = null;
            try {
                await this.ensureBodyPaths();
                const res = await fetch(
                    `/exercises/item/${type}/${detail.id}`,
                    {
                        headers: { Accept: "application/json" },
                    },
                );
                if (res.ok) {
                    this.active = await res.json();
                    this.fillEditForm(this.active);
                } else {
                    this.open = false;
                }
            } catch (e) {
                this.open = false;
            } finally {
                this.loading = false;
            }
        },
        fillEditForm(data) {
            this.editForm = {
                name_ru: data.name_ru || "",
                name_en: data.name_en || "",
                short_name_ru: data.short_name_ru || "",
                primary_muscle: data.primary_muscle || "chest",
                secondary_muscles: [...(data.secondary_muscles || [])],
                equipment: data.equipment || "barbell",
                gif_url: data.gif_url || "",
                video_url: data.video_url || "",
                images_text: (data.images || []).join("\n"),
                instructions_text: (data.instructions_ru || []).join("\n"),
            };
        },
        close() {
            if (this.routineModalOpen) {
                this.routineModalOpen = false;
                return;
            }
            this.open = false;
            this.editMode = false;
            this.menuOpen = false;
            this.active = null;
        },
        toggleSecondary(arr, key) {
            const idx = arr.indexOf(key);
            if (idx === -1) arr.push(key);
            else arr.splice(idx, 1);
        },
        linesToArray(text) {
            return String(text || "")
                .split("\n")
                .map((s) => s.trim())
                .filter(Boolean);
        },
        async saveEdit() {
            if (!this.active || this.savingEdit) return;
            this.savingEdit = true;
            try {
                const res = await fetch(
                    `/exercises/item/${this.active.exercise_type}/${this.active.exercise_id}`,
                    {
                        method: "PATCH",
                        headers: {
                            "Content-Type": "application/json",
                            Accept: "application/json",
                            "X-CSRF-TOKEN": document.querySelector(
                                'meta[name="csrf-token"]',
                            ).content,
                        },
                        body: JSON.stringify({
                            name_ru: this.editForm.name_ru,
                            name_en: this.editForm.name_en || null,
                            short_name_ru: this.editForm.short_name_ru,
                            primary_muscle: this.editForm.primary_muscle,
                            secondary_muscles: this.editForm.secondary_muscles,
                            equipment: this.editForm.equipment,
                            gif_url: this.editForm.gif_url || null,
                            video_url: this.editForm.video_url || null,
                            images: this.linesToArray(
                                this.editForm.images_text,
                            ),
                            instructions_ru: this.linesToArray(
                                this.editForm.instructions_text,
                            ),
                        }),
                    },
                );
                if (res.ok) {
                    this.active = await res.json();
                    this.fillEditForm(this.active);
                    this.editMode = false;
                    this.showToast("Изменения сохранены");
                    window.dispatchEvent(
                        new CustomEvent("exercise-updated", {
                            detail: this.active,
                        }),
                    );
                } else {
                    const err = await res.json().catch(() => ({}));
                    window.dispatchEvent(
                        new CustomEvent("toast", {
                            detail: {
                                message:
                                    err.message ||
                                    "Проверьте правильность заполнения полей",
                                type: "error",
                            },
                        }),
                    );
                }
            } finally {
                this.savingEdit = false;
            }
        },
        async toggleFavorite() {
            if (!this.active) return;
            const res = await fetch("/exercises/favorite", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    Accept: "application/json",
                    "X-CSRF-TOKEN": document.querySelector(
                        'meta[name="csrf-token"]',
                    ).content,
                },
                body: JSON.stringify({
                    exercise_type: this.active.exercise_type,
                    exercise_id: this.active.exercise_id,
                }),
            });
            if (res.ok) {
                const data = await res.json();
                this.active.is_favorite = data.is_favorite;
                this.showToast(
                    data.is_favorite
                        ? "Добавлено в избранное"
                        : "Убрано из избранного",
                );
                window.dispatchEvent(
                    new CustomEvent("exercise-updated", {
                        detail: this.active,
                    }),
                );
            }
        },
        async openAddToRoutine() {
            this.routineModalOpen = true;
            if (!this.routinesLoaded) {
                try {
                    const res = await fetch("/routines-api/list", {
                        headers: { Accept: "application/json" },
                    });
                    if (res.ok) {
                        this.routines = await res.json();
                        this.routinesLoaded = true;
                    }
                } catch (e) {}
            }
        },
        async confirmAddToRoutine(routineId) {
            if (!this.active || this.addingToRoutine) return;
            this.addingToRoutine = true;
            try {
                const res = await fetch("/exercises/add-to-routine", {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        Accept: "application/json",
                        "X-CSRF-TOKEN": document.querySelector(
                            'meta[name="csrf-token"]',
                        ).content,
                    },
                    body: JSON.stringify({
                        routine_id: routineId,
                        exercise_type: this.active.exercise_type,
                        exercise_id: this.active.exercise_id,
                    }),
                });
                if (res.ok) {
                    const data = await res.json();
                    this.routineModalOpen = false;
                    this.showToast(data.message);
                }
            } finally {
                this.addingToRoutine = false;
            }
        },
        async deleteCustomExercise() {
            if (!this.active || this.active.exercise_type !== "custom") return;
            if (!confirm(`Удалить личное упражнение «${this.active.name_ru}»?`))
                return;
            const res = await fetch(
                `/exercises/custom/${this.active.exercise_id}`,
                {
                    method: "DELETE",
                    headers: {
                        Accept: "application/json",
                        "X-CSRF-TOKEN": document.querySelector(
                            'meta[name="csrf-token"]',
                        ).content,
                    },
                },
            );
            if (res.ok) {
                const deletedKey = this.active.key;
                this.close();
                this.showToast("Упражнение удалено");
                window.dispatchEvent(
                    new CustomEvent("exercise-deleted", {
                        detail: { key: deletedKey },
                    }),
                );
            }
        },
        renderBodySvg(side) {
            const d = this.bodyPaths?.[`${this.gender}_${side}`];
            if (!d || !d.parts?.length) return "";
            const pathsHtml = d.parts
                .map((part) => {
                    const fill = this.partColor(part);
                    return part.paths
                        .map(
                            (p) =>
                                `<path d="${p}" fill="${fill}" stroke="#181c23" stroke-width="2" />`,
                        )
                        .join("");
                })
                .join("");
            return `<svg viewBox="${d.viewBox || "0 0 724 1448"}" style="width: 100%; height: 220px;">${pathsHtml}</svg>`;
        },
        partColor(part) {
            if (part.type === "hair") return "#1f2937";
            if (part.type === "body") return "#374151";
            if (!this.active) return "#4b5563";
            const pm = this.editMode
                ? this.editForm.primary_muscle
                : this.active.primary_muscle;
            const sec = this.editMode
                ? this.editForm.secondary_muscles
                : this.active.secondary_muscles || [];
            if (pm === "full_body" && part.muscles.length > 0) return "#0984e3";
            if (part.muscles.includes(pm)) return "#0984e3";
            if (part.muscles.some((m) => sec.includes(m))) return "#74b9ff";
            return "#4b5563";
        },
    };
}
