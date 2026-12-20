<script setup lang="ts">
import {Head} from '@inertiajs/vue3'
import {mdiAccount, mdiLock, mdiEye, mdiEyeOff, mdiShieldAccount} from '@mdi/js'
import {reactive, ref} from "vue";
import {useToast} from "@/shared/composables/useToast";
import {authApi} from "@/domains/auth/services/authApi";
import ToastContainer from "@/shared/components/ui/ToastContainer.vue";

defineProps<{
    ssoEnabled: boolean
}>()

const form = reactive({
    username: "",
    password: "",
    remember: false,
})

const showPassword = ref(false);
const loading = ref(false);
const toast = useToast();

async function submit(): Promise<void> {
    if (loading.value) {
        return;
    }

    loading.value = true;

    await authApi.refreshCsrf()
    const result = await authApi.login(form)
    if (result.success) {
        window.location.href = result.redirect || '/dashboard'
        return
    }

    toast.error(result.message ?? 'Login Failed. Please try again.')
    loading.value = false
}
</script>

<template>
    <Head title="Login"/>
    <div class="relative min-h-dvh bg-primary-deep">
        <div class="fixed inset-0" aria-hidden="true">
            <video class="pointer-events-none size-full object-cover" autoplay muted loop playsinline preload="auto">
                <source src="/assets/JARGAS_LOGIN_VIDEO.mp4" type="video/mp4"/>
            </video>
            <div class="absolute inset-0 bg-linear-135/srgb from-primary-deep/62 via-primary/25 to-secondary-deep/58"
                 aria-hidden="true"></div>
        </div>
        <main class="relative flex min-h-dvh items-center justify-center px-4 py-7">
            <v-card
                variant="flat"
                class="w-full max-w-105 motion-safe:animate-card-in rounded-3xl! border border-white/45! bg-white/92! px-6! py-7! sm:px-9! sm:py-10! shadow-2xl! shadow-primary-deep/35! backdrop-blur-lg"
            >
                <div
                    class="mb-3 text-center"
                >
                    <img
                        src="/assets/jarvis-icon-text.png" alt="Jarvis Icon Text"
                        class="mx-auto mb-4 w-20"
                    />
                    <h1 class="text-[26px] font-bold tracking-tight text-slate-900">
                        Welcome Back
                    </h1>
                    <p
                        class="text-sm text-slate-600">
                        Login to your account
                    </p>
                    <form
                        class="my-4 space-y-4 [&_.v-field]:rounded-xl!"
                        @submit.prevent="submit"
                        @keydown.ctrl.enter.prevent="submit"
                    >
                        <v-text-field
                            v-model="form.username"
                            name="username"
                            autofocus
                            placeholder="Username"
                            :prepend-inner-icon="mdiAccount"
                            autocomplete="username"
                            required
                            density="comfortable"
                            rounded="xl"
                            bg-color="white"/>

                        <v-text-field
                            v-model="form.password"
                            name="password"
                            placeholder="Password"
                            autocomplete="current-password"
                            required
                            density="comfortable"
                            rounded="xl"
                            bg-color="white"
                            :type="showPassword ? 'text' : 'password'"
                            :prepend-inner-icon="mdiLock"
                            :append-inner-icon="showPassword ? mdiEyeOff : mdiEye"
                            @click:append-inner="showPassword = !showPassword"
                        />
                        <v-btn
                            type="submit" block size="large" variant="flat"
                            class=" rounded-xl! bg-jars-navy-dark! text-white!"
                            :loading="loading"
                        >
                            Sign In
                        </v-btn>
                        <v-checkbox
                            v-model="form.remember"
                            label="Remember me"
                            color="primary"
                            density="compact"
                            hide-details
                            class="flex-none text-slate-600"
                        />
                    </form>
                    <template v-if="ssoEnabled">
                        <div class="my-4 flex items-center gap-3 text-xs text-slate-500">
                            <span class="h-px flex-1 bg-slate-300"></span>
                            atau
                            <span class="h-px flex-1 bg-slate-300"></span>
                        </div>
                        <v-btn
                            href="/auth/sso/redirect" data-native block size="large" variant="outlined"
                            class="rounded-xl!"
                            :prepend-icon="mdiShieldAccount"
                            :disabled="loading"
                        >
                            Masuk dengan SSO
                        </v-btn>
                    </template>
                    <p
                        class="mt-6 text-center text-xs text-slate-500">
                        &copy; 2026 FSHMIRAVM
                    </p>
                </div>
            </v-card>
        </main>
        <ToastContainer/>
    </div>
</template>
