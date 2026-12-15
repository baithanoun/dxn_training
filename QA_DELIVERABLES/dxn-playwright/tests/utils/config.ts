import dotenv from 'dotenv';
import path from 'path';

// Ensure env loaded even when imported outside playwright config
dotenv.config({ path: path.resolve(process.cwd(), '.env') });

export const config = {
  // Real target: dxn-admin-web (Vite dev) at localhost:5173, basename /admin.
  // `localhost` (not 127.0.0.1) matches Laravel's CORS allow-list for dev.
  // For the Laravel-served production build use http://127.0.0.1:8000 instead.
  baseURL: process.env.BASE_URL || 'http://localhost:5173',
  apiBaseURL: process.env.API_BASE_URL || 'http://127.0.0.1:8000',

  users: {
    // Seeded local Laravel admin (dxn-api/.env ADMIN_EMAIL/ADMIN_PASSWORD).
    // Only needed by the opt-in real-backend spec; mocked specs ignore it.
    admin: {
      email: process.env.ADMIN_EMAIL || 'admin@dxn.local',
      password: process.env.ADMIN_PASSWORD || 'change-me-locally',
    },
  },

  featureFlags: {
    a11y: process.env.ENABLE_A11Y_TESTS !== 'false',
    perf: process.env.ENABLE_PERF_TESTS !== 'false',
    visual: process.env.ENABLE_VISUAL_TESTS === 'true',
  },

  timeouts: {
    action: 10000,
    navigation: 15000,
    api: 10000,
  },

  performance: {
    maxLCP: 2500,
    maxFCP: 1800,
    maxTTI: 3500,
    maxCLS: 0.1,
  },
} as const;

export type UserRole = 'admin';
