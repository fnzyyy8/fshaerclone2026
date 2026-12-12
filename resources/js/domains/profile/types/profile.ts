// Props of the My Profile page (AuthController@me).

export interface UserSignature {
    has_signature: boolean;
    image_url: string | null;
    updated_at: string | null;
}

export interface ProfileUser {
    name: string;
    full_name: string | null;
    username: string;
    email: string | null;
    is_active: boolean;
    roles: string[];
    last_login: string | null;
    signature: UserSignature;
}
