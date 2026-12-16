import './bootstrap';
import './libs/trix';

import { createApp } from 'vue/dist/vue.esm-bundler.js';

const navigation = document.querySelector('#navigation-vue-app');

if (navigation) {
    createApp({
        data() {
            return {
                open: false,
                dropdownOpen: false,
            };
        },
        mounted() {
            this.handleOutsideClick = (event) => {
                const dropdown = this.$refs.dropdownRoot;

                if (dropdown && !dropdown.contains(event.target)) {
                    this.dropdownOpen = false;
                }
            };

            document.addEventListener('click', this.handleOutsideClick);
        },
        beforeUnmount() {
            document.removeEventListener('click', this.handleOutsideClick);
        },
    }).mount(navigation);
}
