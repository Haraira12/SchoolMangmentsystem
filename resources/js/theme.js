import { ref } from 'vue'

const STORAGE_KEY = 'sms-theme'

function initialTheme() {
    try {
        const saved = localStorage.getItem(STORAGE_KEY)
        if (saved === 'light' || saved === 'dark') return saved
        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
    } catch (e) {
        return 'light'
    }
}

// 'light' = v13 Burgundy Rose, 'dark' = v14 Midnight Dark
export const theme = ref(initialTheme())

export function applyTheme(value) {
    theme.value = value
    document.documentElement.classList.toggle('dark', value === 'dark')
    try {
        localStorage.setItem(STORAGE_KEY, value)
    } catch (e) {
        // storage unavailable — theme still applies for this session
    }
}

export function toggleTheme() {
    applyTheme(theme.value === 'dark' ? 'light' : 'dark')
}

export function initTheme() {
    applyTheme(theme.value)
}
