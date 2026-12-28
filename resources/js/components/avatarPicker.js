export function avatarPicker(initialAvatar) {
    return {
        preview: initialAvatar,
        removeAvatar: false,

        onFileChange(event) {
            this.removeAvatar = false;
            const file = event.target.files?.[0];
            if (!file) return;

            const reader = new FileReader();
            reader.onload = (e) => {
                this.preview = e.target.result;
            };
            reader.readAsDataURL(file);
        },

        saveGender(form) {
            if (form?.gender?.value) {
                localStorage.setItem("body_gender", form.gender.value);
            }
        },
    };
}
