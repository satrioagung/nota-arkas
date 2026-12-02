import './bootstrap';
import ApexCharts from 'apexcharts';
import { createIcons, icons } from 'lucide';

window.ApexCharts = ApexCharts;

window.renderLucideIcons = () => {
    createIcons({ icons });
};

window.toast = (message, type = 'info', title = null) => {
    window.dispatchEvent(
        new CustomEvent('toast', {
            detail: { message, type, title },
        })
    );
};

document.addEventListener('DOMContentLoaded', () => {
    window.renderLucideIcons();
});

document.addEventListener('livewire:navigated', () => {
    window.renderLucideIcons();
});

document.addEventListener('livewire:init', () => {
    if (window.Livewire) {
        window.Livewire.hook('morphed', () => {
            window.renderLucideIcons();
        });
    }
});
