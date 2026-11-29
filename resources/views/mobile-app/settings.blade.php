<x-app-layout>
    <div class="py-12">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white dark:bg-gray-800 overflow-hidden shadow-sm sm:rounded-lg p-6">
                <div class="mb-6">
                    <h2 class="text-xl font-bold text-gray-800 dark:text-white">Mobile App Versions</h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        Controls the update screen in the Quisat mobile app.
                        <strong>Minimum version</strong> blocks any older install until the user updates.
                        <strong>Latest version</strong> shows a dismissible "update available" prompt.
                        Leave a field empty to switch that check off.
                    </p>
                    <p class="mt-2 text-xs text-gray-500">
                        Set the minimum only after the new build is live in the store, otherwise users will be sent to a store page with nothing to install.
                    </p>
                </div>

                @if (session('success'))
                    <div class="mb-4 rounded border border-green-300 bg-green-50 px-4 py-3 text-green-700">
                        {{ session('success') }}
                    </div>
                @endif

                <form method="POST" action="{{ route('mobile-app.settings.update') }}" class="space-y-8">
                    @csrf
                    @method('PUT')

                    @foreach (['android' => 'Android (Google Play)', 'ios' => 'iOS (App Store)'] as $platform => $heading)
                        <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-5">
                            <h3 class="text-lg font-semibold text-gray-800 dark:text-white mb-4">{{ $heading }}</h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                @foreach (['minimum_version' => 'Minimum version (force update)', 'latest_version' => 'Latest version (optional prompt)'] as $field => $label)
                                    @php($name = "{$field}_{$platform}")
                                    <div>
                                        <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label }}</label>
                                        <input type="text" name="{{ $name }}" placeholder="e.g. 1.1.0"
                                            value="{{ old($name, $settings->$name) }}"
                                            class="w-full rounded border border-gray-300 dark:border-gray-600 dark:bg-gray-900 px-3 py-2 text-sm">
                                        @error($name)
                                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endforeach
                                @php($urlName = "{$platform}_store_url")
                                <div class="md:col-span-2">
                                    <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Store URL</label>
                                    <input type="url" name="{{ $urlName }}"
                                        placeholder="{{ $platform === 'ios' ? 'https://apps.apple.com/app/quisat/id0000000000' : 'https://play.google.com/store/apps/details?id=com.katende.quisat' }}"
                                        value="{{ old($urlName, $settings->$urlName) }}"
                                        class="w-full rounded border border-gray-300 dark:border-gray-600 dark:bg-gray-900 px-3 py-2 text-sm">
                                    @error($urlName)
                                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                        </div>
                    @endforeach

                    <div class="rounded-lg border border-gray-200 dark:border-gray-700 p-5">
                        <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Custom message (optional)</label>
                        <textarea name="update_message" rows="3" maxlength="500"
                            placeholder="Shown on the update screen instead of the default text."
                            class="w-full rounded border border-gray-300 dark:border-gray-600 dark:bg-gray-900 px-3 py-2 text-sm">{{ old('update_message', $settings->update_message) }}</textarea>
                        @error('update_message')
                            <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex justify-end">
                        <button type="submit"
                            class="rounded bg-blue-600 px-5 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                            Save Settings
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
