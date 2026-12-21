<template>
    <AuthLayout
        title="Set a new password"
        subtitle="Please choose a strong password with at least 8 characters."
    >
        <div v-if="success" class="text-center space-y-4">
            <div class="w-12 h-12 rounded-full bg-emerald-50 text-secondary border border-emerald-200 mx-auto flex items-center justify-center">
                <CheckCircle2 class="w-6 h-6" />
            </div>

            <h3 class="text-base font-bold text-text-main">
                Password Successfully Reset
            </h3>

            <p class="text-xs text-text-muted leading-relaxed">
                Your password has been updated. You can now log into your member account with your new credentials.
            </p>

            <div class="pt-4">
                <router-link to="/auth/login">
                    <BaseButton variant="primary" fullWidth size="md">
                        Proceed to Sign In &rarr;
                    </BaseButton>
                </router-link>
            </div>
        </div>

        <form v-else @submit.prevent="handleReset" class="space-y-4">
            <p class="text-sm text-text-muted">Resetting the password for {{ email || 'your account' }}.</p>
            <p v-if="errors.token" role="alert" class="text-sm text-danger">{{ errors.token }}</p>

            <BaseInput
                v-model="password"
                type="password"
                label="New Password"
                placeholder="Minimum 8 characters"
                :error="errors.password"
                required
            />

            <BaseInput
                v-model="passwordConfirmation"
                type="password"
                label="Confirm New Password"
                placeholder="Re-enter password"
                :error="errors.passwordConfirmation"
                required
            />

            <div class="pt-2">
                <BaseButton
                    variant="primary"
                    size="lg"
                    type="submit"
                    fullWidth
                    :loading="isLoading"
                >
                    Update Password
                </BaseButton>
                <p v-if="formError" role="alert" class="mt-3 text-sm text-danger">{{ formError }}</p>
            </div>

            <div class="text-center pt-2">
                <router-link
                    to="/auth/login"
                    class="text-xs font-semibold text-primary hover:text-primary-hover"
                >
                    &larr; Return to Sign In
                </router-link>
            </div>
        </form>
    </AuthLayout>
</template>

<script setup>
import { ref } from 'vue';
import { useRoute } from 'vue-router';
import axios from 'axios';
import AuthLayout from '@/layouts/AuthLayout.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import { CheckCircle2 } from 'lucide-vue-next';

const route = useRoute();
const token = ref(String(route.query.token || ''));
const email = ref(String(route.query.email || ''));
const password = ref('');
const passwordConfirmation = ref('');
const isLoading = ref(false);
const success = ref(false);
const formError = ref('');

const errors = ref({
    token: '',
    password: '',
    passwordConfirmation: ''
});

const handleReset = async () => {
    errors.value = { token: '', password: '', passwordConfirmation: '' };
    formError.value = '';

    if (!token.value) {
        errors.value.token = 'Open the reset link from your email.';
        return;
    }
    if (!password.value || password.value.length < 8) {
        errors.value.password = 'Password must be at least 8 characters';
        return;
    }
    if (password.value !== passwordConfirmation.value) {
        errors.value.passwordConfirmation = 'Passwords do not match';
        return;
    }

    isLoading.value = true;
    try {
        await axios.get('/sanctum/csrf-cookie');
        await axios.post('/api/v1/auth/reset-password', {
            email: email.value,
            token: token.value,
            password: password.value,
            password_confirmation: passwordConfirmation.value,
        });
        success.value = true;
    } catch (error) {
        formError.value = error.response?.data?.message || 'Password reset failed.';
        errors.value.password = error.response?.data?.errors?.password?.[0] || '';
    } finally {
        isLoading.value = false;
    }
};
</script>
