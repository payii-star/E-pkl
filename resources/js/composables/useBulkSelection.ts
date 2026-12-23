import { computed, ref, watch, type ComputedRef } from 'vue'

export function useBulkSelection(selectableIds: ComputedRef<number[]>) {
    const selectionMode = ref(false)
    const selectedIds = ref<number[]>([])

    watch(selectableIds, (ids) => {
        const allowed = new Set(ids)
        selectedIds.value = selectedIds.value.filter((id) => allowed.has(id))
        if (ids.length === 0 && selectionMode.value) {
            selectionMode.value = false
        }
    })

    const selectedCount = computed(() => selectedIds.value.length)

    const isAllSelected = computed(
        () =>
            selectableIds.value.length > 0 &&
            selectableIds.value.every((id) => selectedIds.value.includes(id))
    )

    function isSelected(id: number): boolean {
        return selectedIds.value.includes(id)
    }

    function toggleItem(id: number) {
        if (!selectableIds.value.includes(id)) return
        if (isSelected(id)) {
            selectedIds.value = selectedIds.value.filter((item) => item !== id)
        } else {
            selectedIds.value = [...selectedIds.value, id]
        }
    }

    function toggleSelectAll() {
        if (isAllSelected.value) {
            selectedIds.value = []
        } else {
            selectedIds.value = [...selectableIds.value]
        }
    }

    function toggleSelectionMode() {
        selectionMode.value = !selectionMode.value
        selectedIds.value = []
    }

    function exitSelectionMode() {
        selectionMode.value = false
        selectedIds.value = []
    }

    return {
        selectionMode,
        selectedIds,
        selectedCount,
        isAllSelected,
        isSelected,
        toggleItem,
        toggleSelectAll,
        toggleSelectionMode,
        exitSelectionMode,
    }
}
