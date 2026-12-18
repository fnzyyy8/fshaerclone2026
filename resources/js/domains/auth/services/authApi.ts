import {api} from '@/shared/utils/api'

export interface LoginForm {
    username: string
    password: string
    remember: boolean
}

export const authApi = {

    refreshCsrf: () => api({url: '/csrf-token'}),

    login: (data: LoginForm) => api<{ redirect?: string }>({
        method: 'post',
        url: '/login',
        data
    }, 'Network error. Please check your connection and try again')
}
