<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import type { CoreSelectOption } from '../../types';

defineOptions({ inheritAttrs: false });

const props = withDefaults(defineProps<{
    id: string;
    modelValue: string | number | null;
    options: CoreSelectOption[];
    placeholder?: string;
    disabled?: boolean;
    invalid?: boolean;
    describedBy?: string;
}>(), {
    placeholder: 'Search options',
    disabled: false,
    invalid: false,
});

const emit = defineEmits<{ 'update:modelValue': [value: string | number] }>();
const listId = `mc-select-list-${useId()}`;
const root = ref<HTMLElement | null>(null);
const listbox = ref<HTMLUListElement | null>(null);
const query = ref('');
const isOpen = ref(false);
const openUpward = ref(false);
const activeIndex = ref(0);
const selectedOption = computed(() => props.options.find((option) => String(option.value) === String(props.modelValue)));
const visibleOptions = computed(() => {
    const needle = query.value.trim().toLocaleLowerCase();

    return needle ? props.options.filter((option) => option.label.toLocaleLowerCase().includes(needle)) : props.options;
});

watch(visibleOptions, async () => {
    activeIndex.value = 0;
    if (isOpen.value) {
        await nextTick();
        updatePlacement();
    }
});

function updatePlacement(): void {
    const input = root.value?.querySelector('input[role="combobox"]');
    const list = listbox.value;
    if (!input || !list) return;

    const inputBounds = input.getBoundingClientRect();
    const listHeight = list.getBoundingClientRect().height;
    const availableBelow = window.innerHeight - inputBounds.bottom;
    const availableAbove = inputBounds.top;
    openUpward.value = listHeight > availableBelow && availableAbove > availableBelow;
}

watch(isOpen, async (open) => {
    if (open) {
        await nextTick();
        updatePlacement();
        window.addEventListener('resize', updatePlacement);
        window.addEventListener('scroll', updatePlacement, true);
    } else {
        window.removeEventListener('resize', updatePlacement);
        window.removeEventListener('scroll', updatePlacement, true);
        openUpward.value = false;
    }
});

onBeforeUnmount(() => {
    window.removeEventListener('resize', updatePlacement);
    window.removeEventListener('scroll', updatePlacement, true);
});

function open(): void {
    if (!props.disabled) {
        query.value = '';
        const selectedIndex = props.options.findIndex((option) => String(option.value) === String(props.modelValue));
        // Keep the list neutral when no value is selected so ArrowDown reaches its first item.
        activeIndex.value = selectedIndex >= 0 ? selectedIndex : -1;
        isOpen.value = true;
    }
}

function close(): void {
    isOpen.value = false;
    query.value = '';
}

function onFocusout(event: FocusEvent): void {
    if (!root.value?.contains(event.relatedTarget as Node | null)) {
        close();
    }
}

function choose(option: CoreSelectOption): void {
    emit('update:modelValue', option.value);
    close();
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        event.preventDefault();
        close();
    } else if (event.key === 'ArrowDown') {
        event.preventDefault();
        if (!isOpen.value) open();
        else if (visibleOptions.value.length) activeIndex.value = Math.min(activeIndex.value + 1, visibleOptions.value.length - 1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        if (!isOpen.value) open();
        else if (visibleOptions.value.length) activeIndex.value = Math.max(activeIndex.value - 1, 0);
    } else if (event.key === 'Enter' && isOpen.value && visibleOptions.value[activeIndex.value]) {
        event.preventDefault();
        choose(visibleOptions.value[activeIndex.value]);
    }
}
</script>

<template>
    <div ref="root" class="mc-search-select" @focusout="onFocusout">
        <input
            :id="id"
            class="mc-control"
            :class="{ 'mc-control--invalid': invalid }"
            type="text"
            role="combobox"
            aria-autocomplete="list"
            autocomplete="off"
            :value="isOpen ? query : (selectedOption?.label ?? '')"
            :placeholder="placeholder"
            :disabled="disabled"
            :aria-expanded="isOpen"
            :aria-controls="listId"
            :aria-activedescendant="isOpen && visibleOptions[activeIndex] ? `${listId}-option-${activeIndex}` : undefined"
            :aria-invalid="invalid || undefined"
            :aria-describedby="describedBy"
            @focus="open"
            @input="query = ($event.target as HTMLInputElement).value; isOpen = true"
            @keydown="onKeydown"
        >
        <ul v-if="isOpen" ref="listbox" :id="listId" class="mc-select-list" :class="{ 'mc-select-list--up': openUpward }" role="listbox">
            <li
                v-for="(option, index) in visibleOptions"
                :id="`${listId}-option-${index}`"
                :key="String(option.value)"
                class="mc-select-option"
                :class="{ 'mc-select-option--active': index === activeIndex, 'mc-select-option--selected': String(option.value) === String(modelValue) }"
                role="option"
                :aria-selected="String(option.value) === String(modelValue)"
                @mousedown.prevent
                @click="choose(option)"
            >
                {{ option.label }}
            </li>
            <li v-if="visibleOptions.length === 0" class="mc-select-empty" role="status">No matching options</li>
        </ul>
    </div>
</template>
