import type { UserSignature } from '@/domains/profile/types/profile';
import { api } from '@/shared/utils/api';

// JSON endpoints behind the My Profile page.

export function updateProfile(data: { full_name: string; email: string }) {
    return api({ method: 'put', url: '/profile', data }, 'Failed to update profile');
}

export function changePassword(data: { current_password: string; new_password: string; new_password_confirmation: string }) {
    return api({ method: 'post', url: '/change-password', data }, 'Failed to change password');
}

export function saveDrawnSignature(signature: string) {
    return api<{ data?: UserSignature }>({ method: 'post', url: '/profile/signature', data: { mode: 'draw', signature } }, 'Gagal menyimpan tanda tangan.');
}

export function uploadSignature(file: File, removeWhiteBackground: boolean) {
    const data = new FormData();
    data.append('mode', 'upload');
    data.append('signature_file', file);
    data.append('remove_white_bg', removeWhiteBackground ? '1' : '0');
    return api<{ data?: UserSignature }>({ method: 'post', url: '/profile/signature', data }, 'Gagal mengupload tanda tangan.');
}

export function deleteSignature() {
    return api({ method: 'delete', url: '/profile/signature' }, 'Gagal menghapus tanda tangan.');
}
