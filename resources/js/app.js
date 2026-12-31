import './bootstrap';
import Alpine from 'alpinejs';
import {
    AlertCircle,
    CheckCircle2,
    createIcons,
    Eye,
    EyeOff,
    Loader2,
    Lock,
    LogOut,
    Mail,
    ShieldCheck,
    User,
} from 'lucide';

const icons = {
    AlertCircle,
    CheckCircle2,
    Eye,
    EyeOff,
    Loader2,
    Lock,
    LogOut,
    Mail,
    ShieldCheck,
    User,
};

document.addEventListener('DOMContentLoaded', () => {
    createIcons({ icons });
});

window.Alpine = Alpine;
Alpine.start();
