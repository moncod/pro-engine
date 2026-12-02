<?php

namespace App\Domain\Generation;

final class TopNavigationLayoutRenderer implements LayoutPresetRenderer
{
    public const ID = 'top-navigation';

    public const VERSION = '1.0.0';

    public function id(): string
    {
        return self::ID;
    }

    public function version(): string
    {
        return self::VERSION;
    }

    /**
     * @param  array<string, string>  $files
     * @return array<string, string>
     */
    public function apply(array $files, bool $restrictedValidation = false): array
    {
        foreach (['web/package.json', 'web/src/app.ts', 'generation-manifest.json'] as $required) {
            if (! isset($files[$required])) {
                throw new PresetValidationException(["Generated web artifact is missing {$required}."]);
            }
        }

        $sourceRoot = base_path('packages/layout-presets/web-portal/top-navigation/versions/'.self::VERSION.'/src');
        foreach (['TopNavigationShell.vue', 'navigation.ts', 'tokens.css', 'tokens.ts', 'types.ts', 'index.ts'] as $source) {
            $bytes = file_get_contents($sourceRoot.'/'.$source);
            if ($bytes === false) {
                throw new PresetValidationException(["Top Navigation source {$source} could not be read."]);
            }
            $files['web/src/layout-presets/top-navigation/'.$source] = $bytes;
        }
        $files['web/src/layouts/AppLayout.vue'] = $this->layoutWrapper();
        $files['backend/app/Http/Middleware/HandleInertiaRequests.php'] = $this->inertiaMiddleware(
            $files['backend/app/Http/Middleware/HandleInertiaRequests.php'] ?? null,
        );
        $files['backend/tests/Feature/TopNavigationTest.php'] = $this->backendNavigationTest();

        $manifest = json_decode($files['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($manifest)) {
            throw new PresetValidationException(['Generated manifest is malformed.']);
        }
        $manifest['layout_preset'] = [
            'surface' => 'web_portal',
            'id' => self::ID,
            'version' => self::VERSION,
            'lifecycle' => 'supported',
            'validation_scope' => $restrictedValidation ? 'restricted_synthetic' : 'ordinary',
            'evidence' => 'passed',
        ];
        unset($files['generation-manifest.json']);
        ksort($files, SORT_STRING);
        $manifest['files'] = collect($files)
            ->map(fn (string $bytes, string $path): array => [
                'path' => $path,
                'sha256' => hash('sha256', $bytes),
            ])->values()->all();
        $files['generation-manifest.json'] = json_encode(
            $manifest,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        )."\n";
        ksort($files, SORT_STRING);

        return $files;
    }

    private function layoutWrapper(): string
    {
        return <<<'VUE'
<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useI18n } from 'vue-i18n';
import TopNavigationShell from '../layout-presets/top-navigation/TopNavigationShell.vue';
import { buildTopNavigation } from '../layout-presets/top-navigation/navigation';

type AppPageProps = {
    auth?: { user?: { id: string; name: string; email: string; permissions: string[] } | null };
};
const page = usePage<AppPageProps>();
const { locale, t } = useI18n();
const menuOpen = ref(false);
const destinations = computed(() => buildTopNavigation({
    authenticated: Boolean(page.props.auth?.user),
    permissions: page.props.auth?.user?.permissions ?? [],
    currentUrl: page.url,
    labels: {
        home: { en: 'Home', km: 'ទំព័រដើម' },
        catalog: { en: 'Assets', km: 'ទ្រព្យសម្បត្តិ' },
        requests: { en: 'Create asset', km: 'បង្កើតទ្រព្យសម្បត្តិ' },
        account: { en: 'Security', km: 'សុវត្ថិភាព' },
    },
}).map((destination) => ({
    ...destination,
    href: destination.id === 'catalog' ? '/assets'
        : destination.id === 'requests' ? '/assets/create'
        : destination.id === 'account' ? '/mfa/setup'
        : '/',
    visible: destination.id === 'requests'
        ? (page.props.auth?.user?.permissions ?? []).includes('assets.create')
        : destination.visible,
})));
function switchLocale(): void {
    const next = locale.value === 'en' ? 'km' : 'en';
    router.post('/locale', { locale: next }, { preserveScroll: true });
}
</script>

<template>
    <TopNavigationShell
        v-model:menu-open="menuOpen"
        :brand-name="t('app.name')"
        :language="locale === 'km' ? 'km' : 'en'"
        :destinations="destinations"
    >
        <template #actions>
            <button type="button" class="layout-action" @click="switchLocale">
                {{ t('app.language') }} · {{ locale === 'en' ? 'ខ្មែរ' : 'English' }}
            </button>
            <button
                v-if="page.props.auth?.user"
                type="button"
                class="layout-action"
                @click="router.post('/logout')"
            >
                {{ t('app.signOut') }}
            </button>
        </template>
        <slot />
    </TopNavigationShell>
</template>

<style scoped>
.layout-action { min-height: 2.5rem; border: 1px solid var(--tn-color-border); border-radius: var(--tn-radius-control); background: var(--tn-color-surface); color: var(--tn-color-text); cursor: pointer; padding: 0.5rem 0.75rem; }
</style>
VUE;
    }

    private function inertiaMiddleware(mixed $current): string
    {
        if (! is_string($current)) {
            throw new PresetValidationException(['Generated web artifact is missing the Inertia middleware.']);
        }
        $needle = "            'auth' => ['user' => \$request->user()?->only(['id', 'name', 'email'])],";
        $rolesNeedle = "                'roles' => \$request->user()->getRoleNames()->values()->all(),";
        if (substr_count($current, $rolesNeedle) === 1) {
            return str_replace(
                $rolesNeedle,
                $rolesNeedle."\n                'permissions' => \$request->user()->getAllPermissions()->pluck('name')->values()->all(),",
                $current,
            );
        }
        if (substr_count($current, $needle) !== 1) {
            throw new PresetValidationException(['The generated Inertia auth insertion point is missing or ambiguous.']);
        }

        return str_replace($needle, <<<'PHP'
            'auth' => ['user' => $request->user() ? [
                ...$request->user()->only(['id', 'name', 'email']),
                'permissions' => $request->user()->getAllPermissions()->pluck('name')->values()->all(),
            ] : null],
PHP, $current);
    }

    private function backendNavigationTest(): string
    {
        return <<<'PHP'
<?php

use App\Models\Province;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

test('guest auth props contain no user or permissions', function () {
    $this->get('/login')->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('auth.user', null),
    );
});

test('authenticated user receives exact permission context for top navigation', function () {
    $province = Province::query()->create(['code' => 'TNV', 'name' => 'Top navigation fixture']);
    $user = User::query()->create([
        'name' => 'Portal User',
        'email' => 'portal@example.test',
        'password' => 'test-password',
        'province_id' => $province->id,
        'active' => true,
    ]);
    $user->givePermissionTo(Permission::findOrCreate('assets.view', 'web'));

    $this->actingAs($user)->get('/assets')->assertOk()->assertInertia(
        fn (Assert $page) => $page
            ->where('auth.user.id', $user->id)
            ->where('auth.user.permissions', ['assets.view']),
    );
});
PHP;
    }
}
