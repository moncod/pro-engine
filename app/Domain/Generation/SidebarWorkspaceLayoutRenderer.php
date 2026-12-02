<?php

namespace App\Domain\Generation;

final class SidebarWorkspaceLayoutRenderer implements LayoutPresetRenderer
{
    public const ID = 'sidebar-workspace';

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

        $sourceRoot = base_path('packages/layout-presets/web-portal/sidebar-workspace/versions/'.self::VERSION.'/src');
        foreach (['SidebarWorkspaceShell.vue', 'navigation.ts', 'tokens.css', 'tokens.ts', 'types.ts', 'index.ts'] as $source) {
            $bytes = file_get_contents($sourceRoot.'/'.$source);
            if ($bytes === false) {
                throw new PresetValidationException(["Sidebar Workspace source {$source} could not be read."]);
            }
            $files['web/src/layout-presets/sidebar-workspace/'.$source] = $bytes;
        }
        $files['web/src/layouts/AppLayout.vue'] = $this->layoutWrapper();
        $files['backend/app/Http/Middleware/HandleInertiaRequests.php'] = $this->inertiaMiddleware(
            $files['backend/app/Http/Middleware/HandleInertiaRequests.php'] ?? null,
        );
        $files['backend/tests/Feature/SidebarWorkspaceNavigationTest.php'] = $this->backendNavigationTest();

        $manifest = json_decode($files['generation-manifest.json'], true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($manifest)) {
            throw new PresetValidationException(['Generated manifest is malformed.']);
        }
        $manifest['layout_preset'] = [
            'surface' => 'web_portal',
            'id' => self::ID,
            'version' => self::VERSION,
            'lifecycle' => $restrictedValidation ? 'validating' : 'supported',
            'validation_scope' => $restrictedValidation ? 'restricted_synthetic' : 'ordinary',
            'evidence' => $restrictedValidation ? 'not_run' : 'passed',
        ];
        unset($files['generation-manifest.json']);
        ksort($files, SORT_STRING);
        $manifest['files'] = collect($files)->map(fn (string $bytes, string $path): array => [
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
import SidebarWorkspaceShell from '../layout-presets/sidebar-workspace/SidebarWorkspaceShell.vue';
import { buildSidebarWorkspaceNavigation } from '../layout-presets/sidebar-workspace/navigation';

type AppPageProps = {
    auth?: { user?: { id: string; name: string; email: string; roles: string[] } | null };
};
const page = usePage<AppPageProps>();
const { locale, t } = useI18n();
const expanded = ref(true);
const drawerOpen = ref(false);
const groups = computed(() => buildSidebarWorkspaceNavigation({
    authenticated: Boolean(page.props.auth?.user),
    roles: page.props.auth?.user?.roles ?? [],
    currentUrl: page.url,
    labels: {
        en: t('assets.title', {}, { locale: 'en' }),
        km: t('assets.title', {}, { locale: 'km' }),
    },
}));
function switchLocale(): void {
    const next = locale.value === 'en' ? 'km' : 'en';
    router.post('/locale', { locale: next }, { preserveScroll: true });
}
</script>

<template>
    <SidebarWorkspaceShell
        v-model:expanded="expanded"
        v-model:drawer-open="drawerOpen"
        :brand-name="t('app.name')"
        :language="locale === 'km' ? 'km' : 'en'"
        :groups="groups"
    >
        <template #topbar>
            <strong>{{ t('assets.title') }}</strong>
            <div class="layout-actions">
                <button type="button" class="button secondary" @click="switchLocale">
                    {{ t('app.language') }} · {{ locale === 'en' ? 'ខ្មែរ' : 'English' }}
                </button>
                <button
                    v-if="page.props.auth?.user"
                    type="button"
                    class="button secondary"
                    @click="router.post('/logout')"
                >
                    {{ t('app.signOut') }}
                </button>
            </div>
        </template>
        <slot />
    </SidebarWorkspaceShell>
</template>

<style scoped>
.layout-actions { display: flex; align-items: center; gap: 0.5rem; margin-inline-start: auto; }
</style>
VUE;
    }

    private function inertiaMiddleware(mixed $current): string
    {
        if (! is_string($current)) {
            throw new PresetValidationException(['Generated web artifact is missing the Inertia middleware.']);
        }
        $needle = "            'auth' => ['user' => \$request->user()?->only(['id', 'name', 'email'])],";
        if (str_contains($current, "'roles' => \$request->user()->getRoleNames()->values()->all(),")) {
            return $current;
        }
        if (substr_count($current, $needle) !== 1) {
            throw new PresetValidationException(['The generated Inertia auth insertion point is missing or ambiguous.']);
        }

        return str_replace($needle, <<<'PHP'
            'auth' => ['user' => $request->user() ? [
                ...$request->user()->only(['id', 'name', 'email']),
                'roles' => $request->user()->getRoleNames()->values()->all(),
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
use Spatie\Permission\Models\Role;

test('guest auth props contain no user or roles', function () {
    $this->get('/login')->assertOk()->assertInertia(
        fn (Assert $page) => $page->where('auth.user', null),
    );
});

test('authenticated staff receives exact role context for collapsed navigation', function () {
    $province = Province::query()->create(['code' => 'WRK', 'name' => 'Workspace navigation fixture']);
    $user = User::query()->create([
        'name' => 'Workspace Staff',
        'email' => 'workspace@example.test',
        'password' => 'test-password',
        'province_id' => $province->id,
        'active' => true,
    ]);
    $role = Role::findOrCreate('staff', 'web');
    $role->givePermissionTo(Permission::findOrCreate('assets.view', 'web'));
    $user->assignRole($role);

    $this->actingAs($user)->get('/assets')->assertOk()->assertInertia(
        fn (Assert $page) => $page
            ->where('auth.user.id', $user->id)
            ->where('auth.user.roles', ['staff']),
    );
});
PHP;
    }
}
