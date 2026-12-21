import { defineStore } from 'pinia';
import axios from 'axios';

export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: null,
        roles: [],
        permissions: [],
        isLoading: false,
    }),
    getters: {
        isAuthenticated: (state) => !!state.user,
        isSuperAdmin: (state) => state.roles.includes('Super Admin'),
        isAdmin: (state) => state.roles.includes('Admin') || state.roles.includes('Super Admin'),
        isTreasurer: (state) => state.roles.includes('Treasurer'),
        isMember: (state) => state.roles.includes('Member'),
    },
    actions: {
        setUser(payload) {
            this.user = payload.user;
            this.roles = payload.roles;
            this.permissions = payload.permissions;
        },
        clearUser() {
            this.user = null;
            this.roles = [];
            this.permissions = [];
        },
        async login(credentials) {
            await axios.get('/sanctum/csrf-cookie');
            const { data } = await axios.post('/api/v1/auth/login', credentials);
            this.setUser(data);
            return data;
        },
        async fetchUser() {
            try {
                const { data } = await axios.get('/api/v1/auth/profile');
                this.setUser(data);
                return data;
            } catch (error) {
                this.clearUser();
                throw error;
            }
        },
        hasRole(roleName) {
            return this.roles.includes(roleName);
        },
        hasPermission(permissionName) {
            return this.permissions.includes(permissionName);
        },
        async logout() {
            await axios.post('/api/v1/auth/logout');
            this.clearUser();
        }
    }
});
