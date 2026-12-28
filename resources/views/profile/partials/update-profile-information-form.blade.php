<section x-data="avatarPicker(@js($user->avatar))">
    <header>
        <h2 class="text-lg font-medium text-gray-900">Информация профиля</h2>
        <p class="mt-1 text-sm text-gray-600">Обновите данные.</p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form
        method="post"
        action="{{ route('profile.update') }}"
        enctype="multipart/form-data"
        class="mt-6 space-y-5"
        @submit="saveGender($el)">
        @csrf
        @method('patch')

        {{-- Аватар профиля --}}
        <div>
            <div class="flex items-center gap-4">
                <span class="avatar-circle !w-16 !h-16 !text-2xl overflow-hidden shrink-0">
                    <template x-if="preview && !removeAvatar">
                        <img :src="preview" alt="Avatar" class="w-full h-full object-cover">
                    </template>
                    <template x-if="!preview || removeAvatar">
                        <span>{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                    </template>
                </span>

                <div class="row-gap">
                    <label class="btn btn-gray btn-sm cursor-pointer">
                        Выбрать фото
                        <input
                            type="file"
                            name="avatar"
                            accept="image/*"
                            class="hidden"
                            @change="onFileChange($event)">
                    </label>

                    <input type="hidden" name="remove_avatar" :value="removeAvatar ? 1 : 0">

                    <template x-if="preview && !removeAvatar">
                        <button
                            type="button"
                            @click="removeAvatar = true"
                            class="btn btn-red btn-sm !px-2"
                            title="Удалить фото">
                            <x-icon name="trash" :size="15" />
                        </button>
                    </template>
                </div>
            </div>

            <x-input-error class="mt-1.5" :messages="$errors->get('avatar')" />
        </div>

        <div>
            <x-input-label for="name" value="Имя" />
            <x-text-input id="name" name="name" type="text" class="mt-1 block w-full" :value="old('name', $user->name)" required autofocus autocomplete="name" />
            <x-input-error class="mt-1.5" :messages="$errors->get('name')" />
        </div>

        <div>
            <x-input-label for="gender" value="Пол" />
            <select id="gender" name="gender" class="f-select mt-1">
                <option value="male" @selected(old('gender', $user->gender) === 'male')>Мужской</option>
                <option value="female" @selected(old('gender', $user->gender) === 'female')>Женский</option>
            </select>
            <x-input-error class="mt-1.5" :messages="$errors->get('gender')" />
        </div>

        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" name="email" type="email" class="mt-1 block w-full" :value="old('email', $user->email)" required autocomplete="username" />
            <x-input-error class="mt-1.5" :messages="$errors->get('email')" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
            <div class="mt-2 p-2.5 rounded-lg bg-amber-500/10 border border-amber-500/30 text-xs text-amber-300">
                Ваш адрес почты не подтверждён.
                <button form="send-verification" class="underline font-bold hover:text-white ml-1 bg-transparent border-0 p-0 cursor-pointer text-amber-300">
                    Отправить письмо ещё раз
                </button>
            </div>

            @if (session('status') === 'verification-link-sent')
            <p class="mt-1.5 text-xs font-semibold text-green-400">
                Новая ссылка подтверждения отправлена на вашу почту.
            </p>
            @endif
            @endif
        </div>

        <div class="flex items-center gap-4">
            <x-primary-button>Сохранить</x-primary-button>

            @if (session('status') === 'profile-updated')
            <p
                x-data="{ show: true }"
                x-show="show"
                x-transition
                x-init="setTimeout(() => show = false, 2000)"
                class="text-xs text-green-400 font-semibold">
                Сохранено.
            </p>
            @endif
        </div>
    </form>
</section>