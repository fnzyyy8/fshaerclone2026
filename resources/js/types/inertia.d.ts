import '@inertiajs/core';
import type { BroadcastItem } from '@/shared/types/broadcast';
import type { LayoutData } from '@/shared/types/layout';

// Shape of the user that HandleInertiaRequests::share() sends to every page.
export interface AuthUser {
    id: number;
    name: string;
    full_name: string;
    role: string | null;
    roles: string[];
    /** Signer role (sk, sr, gas_in, cgp) without a signature in My Profile yet. */
    needs_signature: boolean;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            auth: {
                user: AuthUser | null;
            };
            flash: {
                success: string | null;
                error: string | null;
                warning: string | null;
            };
            layout: LayoutData | null;
            broadcasts: BroadcastItem[];
        };
        // Set by pages with setLayoutProps({ title }); read by AppLayout.
        layoutProps: {
            title: string;
        };
    }
}
