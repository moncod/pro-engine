<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { assets } from '../api/client';
const route = useRoute(),
    router = useRouter(),
    assetCode = ref(''),
    name = ref(''),
    error = ref(''),
    saving = ref(false),
    editing = Boolean(route.params.id);
onMounted(async () => {
    if (editing) {
        try {
            const value = await assets.get(String(route.params.id));
            assetCode.value = value.asset_code;
            name.value = value.name;
        } catch (value) {
            error.value =
                value instanceof Error ? value.message : 'Could not load asset';
        }
    }
});
async function save() {
    saving.value = true;
    error.value = '';
    try {
        const value = editing
            ? await assets.update(String(route.params.id), {
                  asset_code: assetCode.value,
                  name: name.value,
              })
            : await assets.create({
                  asset_code: assetCode.value,
                  name: name.value,
              });
        await router.push(`/assets/${value.id}`);
    } catch (value) {
        error.value =
            value instanceof Error ? value.message : 'Could not save asset';
    } finally {
        saving.value = false;
    }
}
</script>
<template>
    <main>
        <div class="page-heading">
            <div>
                <p class="eyebrow">Asset register</p>
                <h1>{{ editing ? 'Edit / កែប្រែ' : 'Create / បង្កើត' }}</h1>
                <p class="lede">Enter a clear code and name for this asset.</p>
            </div>
        </div>
        <form class="card form-card" @submit.prevent="save">
            <div class="field">
                <label for="code">Asset code</label
                ><input id="code" v-model="assetCode" required maxlength="80" />
            </div>
            <div class="field">
                <label for="name">Name / ឈ្មោះ</label
                ><input id="name" v-model="name" required maxlength="200" />
            </div>
            <button :disabled="saving">
                {{ saving ? 'Saving…' : 'Save / រក្សាទុក' }}
            </button>
            <p v-if="error" class="error" role="alert">{{ error }}</p>
        </form>
    </main>
</template>
