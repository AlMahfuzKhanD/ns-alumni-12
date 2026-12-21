<template>
    <AuthLayout
        title="Sign in to your account"
        subtitle="Access your member dashboard, contribution history, and mutual aid portal."
    >
        <form @submit.prevent="handleLogin" class="space-y-5">
            <!-- Identifier (Phone or Email) -->
            <BaseInput
                v-model="form.identifier"
                label="Phone Number or Email"
                placeholder="e.g. 017XXXXXXXX or name@example.com"
                :error="errors.identifier"
                required
            >
                <template #prefix>
                    <User class="w-4 h-4 text-text-muted" />
                </template>
            </BaseInput>

            <!-- Password -->
            <div>
                <BaseInput
                    v-model="form.password"
                    :type="showPassword ? 'text' : 'password'"
                    label="Password"
                    placeholder="Enter your password"
                    :error="errors.password"
                    required
                >
                    <template #prefix>
                        <Lock class="w-4 h-4 text-text-muted" />
                    </template>
                    <template #suffix>
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            class="text-text-muted hover:text-text-main focus:outline-none"
                            tabindex="-1"
                        >
                            <EyeOff v-if="showPassword" class="w-4 h-4" />
                            <Eye v-else class="w-4 h-4" />
                        </button>
                    </template>
                </BaseInput>
            </div>

            <!-- Remember me & Forgot Password -->
            <div class="flex items-center justify-between text-xs">
                <div class="flex items-center space-x-2">
                    <input
                        id="remember"
                        type="checkbox"
                        v-model="form.remember"
                        class="rounded border-border-main text-primary focus:ring-primary h-4 w-4"
                    />
                    <label for="remember" class="text-text-muted select-none cursor-pointer">
                        Remember me
                    </label>
                </div>

                <router-link
                    to="/auth/forgot-password"
                    class="font-semibold text-primary hover:text-primary-hover transition-colors"
                >
                    Forgot password?
                </router-link>
            </div>

            <!-- Submit Button -->
            <BaseButton
                variant="primary"
                size="lg"
                type="submit"
                fullWidth
                :loading="isLoading"
            >
                Sign In to Member Portal
            </BaseButton>
            <p v-if="formError" role="alert" class="text-sm text-danger">{{ formError }}</p>

            <!-- Register Link -->
            <div class="text-center pt-2">
                <p class="text-xs text-text-muted">
                    Not registered yet?
                    <router-link
                        to="/auth/register"
                        class="font-bold text-primary hover:text-primary-hover ml-1"
                    >
                        Apply for Membership &rarr;
                    </router-link>
                </p>
            </div>

        </form>
    </AuthLayout>
</template>

<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import AuthLayout from '@/layouts/AuthLayout.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import { User, Lock, Eye, EyeOff } from 'lucide-vue-next';
import { useAuthStore } from '@/stores/authStore';

const router = useRouter();
const authStore = useAuthStore();

const showPassword = ref(false);
const isLoading = ref(false);
const formError = ref('');

const form = ref({
    identifier: '',
    password: '',
    remember: true
});

const errors = ref({
    identifier: '',
    password: ''
});

const handleLogin = async () => {
    errors.value = { identifier: '', password: '' };
    formError.value = '';

    if (!form.value.identifier) {
        errors.value.identifier = 'Phone or email is required';
        return;
    }
    if (!form.value.password) {
        errors.value.password = 'Password is required';
        return;
    }

    isLoading.value = true;

    try {
        await authStore.login(form.value);
        if (authStore.hasPermission('view-admin-dashboard')) {
            router.push('/admin/dashboard');
        } else if (authStore.hasPermission('view-treasurer-dashboard')) {
            router.push('/admin/treasurer');
        } else {
            router.push('/member/dashboard');
        }
    } catch (error) {
        formError.value = error.response?.data?.message || 'Sign in failed. Please try again.';
        errors.value = {
            identifier: error.response?.data?.errors?.identifier?.[0] || '',
            password: error.response?.data?.errors?.password?.[0] || '',
        };
    } finally {
        isLoading.value = false;
    }
};
</script>
