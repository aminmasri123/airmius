<script setup>
import AppLayout from '@/Components/Auth/Layouts/AppLayout.vue'
import AppButton from '@/Components/UI/AppButton.vue'
import AppLoadingState from '@/Components/UI/AppLoadingState.vue'
import Modal from '@/Components/Modal.vue'
import SavedViewBar from '@/Components/SavedViewBar.vue'
import { Head, router, useForm, usePage } from '@inertiajs/vue3'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useSavedViews } from '@/composables/useSavedViews'
import { promptDialog } from '@/services/dialogService'

const { t } = useI18n()
const tx = (key, params = {}) => t(key, params)

const props = defineProps({
    files: { type: [Array, Object], default: () => [] },
    folders: { type: [Array, Object], default: () => [] },
    currentFolder: { type: Object, default: null },
    scope: { type: Object, default: () => ({ type: 'user' }) },
    search: { type: String, default: '' },
    sort: { type: String, default: 'name-asc' },
    file_sort: { type: String, default: 'name-asc' },
    folder_sort: { type: String, default: 'name-asc' },
    per_page: { type: Number, default: 24 },
    folders_per_page: { type: Number, default: 24 },
    clubs: { type: Array, default: () => [] },
    teams: { type: Array, default: () => [] },
    users: { type: Array, default: () => [] },
    events: { type: Array, default: () => [] },
    capabilities: { type: Object, default: () => ({ upload: true, create_folder: true }) },
})

const showDeleteModal = ref(false)
const showShareModal = ref(false)
const showRenameModal = ref(false)
const deleteTarget = ref(null)
const deleteType = ref('file')
const deleteConfirmation = ref('')
const deleteProcessing = ref(false)
const fileInput = ref(null)
const itemToShare = ref(null)
const shareType = ref('file')
const friendSearch = ref('')
const pageSizeOptions = [12, 24, 36, 48, 72, 100]
const normalizePageSize = (value) => {
    const normalized = Number.parseInt(value, 10)

    return pageSizeOptions.includes(normalized) ? normalized : 24
}
const fileSearch = ref(props.search || '')
const itemsPerPage = ref(normalizePageSize(props.per_page || props.folders_per_page))
const itemSort = ref(props.sort || props.file_sort || props.folder_sort || 'name-asc')
const fileSavedViews = useSavedViews('files', t('search.saved_views_error'))
const renameTarget = ref(null)
const renameType = ref('file')
const page = usePage()
const isFiltering = ref(false)
const showMobileFilters = ref(false)
const showMobileActions = ref(false)
const showUploadModal = ref(false)
const showPreviewModal = ref(false)
const showInfoModal = ref(false)
const uploadProcessing = ref(false)
const selectedFile = ref(null)
const uploadTarget = ref('user')
const uploadClubId = ref(null)
const uploadTeamId = ref(null)
const initialFileItems = () => {
    if (Array.isArray(props.files)) return [...props.files]
    return Array.isArray(props.files?.data) ? [...props.files.data] : []
}
const localFiles = ref(initialFileItems())
const localFilesTotal = ref(Number(props.files?.total ?? localFiles.value.length))
const SEARCH_DEBOUNCE_MS = 350
let searchDebounceTimer = null

const rightsRows = [
    { key: 'read', label: 'files.rights.read', icon: 'la-eye' },
    { key: 'edit', label: 'files.rights.edit', icon: 'la-pen' },
    { key: 'share', label: 'files.rights.share', icon: 'la-share-alt' },
    { key: 'delete', label: 'files.rights.delete', icon: 'la-trash' },
]

const scopeForm = useForm({
    scope: props.scope.type || 'user',
    club_id: props.scope.club_id,
    team_id: props.scope.team_id,
    event_id: props.scope.event_id,
    folder_id: props.scope.folder_id,
})

const uploadForm = useForm({
    scope: scopeForm.scope,
    club_id: scopeForm.club_id,
    team_id: scopeForm.team_id,
    event_id: scopeForm.event_id,
    folder_id: props.currentFolder?.id || null,
    audience: 'club_members',
    file: null,
})

const folderForm = useForm({
    scope: scopeForm.scope,
    club_id: scopeForm.club_id,
    team_id: scopeForm.team_id,
    event_id: scopeForm.event_id,
    parent_id: props.currentFolder?.id || null,
    name: '',
})

const shareForm = useForm({
    target_type: 'user',
    target_id: '',
})

const renameForm = useForm({
    name: '',
    display_name: '',
    audience: 'club_members',
})
const deleteConfirmationInputRef = ref(null)
const renameFolderInputRef = ref(null)
const renameFileInputRef = ref(null)
const shareTargetSelectRef = ref(null)

const scopeOptions = [
    { value: 'user', label: tx('files.scope.user') },
    ...(props.teams.length ? [{ value: 'team', label: tx('files.scope.team') }] : []),
    ...(props.clubs.length ? [{ value: 'club', label: tx('files.scope.club') }] : []),
    ...(props.events.length ? [{ value: 'event', label: tx('files.scope.event') }] : []),
]

const teamLabel = team => team.club_name ? `${team.name} · ${team.club_name}` : team.name

// Selection changes before Inertia returns the corresponding private listing.
const changingWorkspace = computed(() => {
    if (scopeForm.scope !== props.scope.type) return true
    const key = { club: 'club_id', team: 'team_id', event: 'event_id' }[scopeForm.scope]
    return Boolean(key && Number(scopeForm[key]) !== Number(props.scope[key]))
})

const itemSortOptions = [
    { value: 'name-asc', label: tx('files.sort.name_asc') },
    { value: 'name-desc', label: tx('files.sort.name_desc') },
    { value: 'newest', label: tx('files.sort.newest') },
    { value: 'oldest', label: tx('files.sort.oldest') },
]

const activeFolders = computed(() => {
    return folderItems.value
})
const activeFiles = computed(() => {
    return fileItems.value
})
const storageUsage = computed(() => page.props.auth?.user?.storage_usage || null)
const isStorageFull = computed(() => storageUsage.value?.is_full === true)
const uploadFileName = computed(() => uploadForm.file?.name || tx('files.choose_file'))
const uploadTargetReady = computed(() => {
    if (uploadTarget.value === 'club') return Boolean(uploadClubId.value)
    if (uploadTarget.value === 'team') return Boolean(uploadTeamId.value)
    if (uploadTarget.value === 'event') return Boolean(scopeForm.event_id)

    return true
})
const uploadTargetLabel = computed(() => tx(`files.scope.${uploadTarget.value}`))
const deleteTargetName = computed(() => {
    if (!deleteTarget.value) return ''

    return deleteType.value === 'folder' ? deleteTarget.value.name : fileName(deleteTarget.value)
})
const canConfirmDelete = computed(() => deleteConfirmation.value.trim().toLowerCase() === tx('files.delete_word').toLowerCase())
const shareTargets = computed(() => {
    const query = friendSearch.value.trim().toLowerCase()

    if (!query) return props.users

    return props.users.filter((user) => `${user.name || ''}`.toLowerCase().includes(query))
})
watch(shareTargets, targets => {
    if (!targets.some(user => user.id === shareForm.target_id)) shareForm.target_id = ''
})
const fileItems = computed(() => {
    return localFiles.value
})
const folderItems = computed(() => {
    if (Array.isArray(props.folders)) return props.folders
    if (!props.folders || !Array.isArray(props.folders.data)) return []

    return props.folders.data
})
const filesPagination = computed(() => {
    return !Array.isArray(props.files) && props.files && typeof props.files === 'object' ? props.files : null
})
const foldersPagination = computed(() => {
    return !Array.isArray(props.folders) && props.folders && typeof props.folders === 'object' ? props.folders : null
})
const totalFiles = computed(() => localFilesTotal.value || activeFiles.value.length)
const totalFolders = computed(() => foldersPagination.value?.total || activeFolders.value.length)
const currentFilesPage = computed(() => Number(filesPagination.value?.current_page || 1))
const currentFoldersPage = computed(() => Number(foldersPagination.value?.current_page || 1))
const lastFilesPage = computed(() => Number(filesPagination.value?.last_page || 1))
const lastFoldersPage = computed(() => Number(foldersPagination.value?.last_page || 1))
const fileRangeStart = computed(() => {
    if (!activeFiles.value.length) return 0

    return (currentFilesPage.value - 1) * itemsPerPage.value + 1
})
const fileRangeEnd = computed(() => {
    if (!activeFiles.value.length) return 0

    return Math.min(currentFilesPage.value * itemsPerPage.value, totalFiles.value)
})
const folderRangeStart = computed(() => {
    if (!activeFolders.value.length) return 0

    return (currentFoldersPage.value - 1) * itemsPerPage.value + 1
})
const folderRangeEnd = computed(() => {
    if (!activeFolders.value.length) return 0

    return Math.min(currentFoldersPage.value * itemsPerPage.value, totalFolders.value)
})
const hasActiveSearch = computed(() => fileSearch.value.trim() !== '')
const emptyStateText = computed(() => {
    if (!hasActiveSearch.value) {
        return tx('files.empty_folder')
    }

    return tx('files.no_results', { query: fileSearch.value.trim() })
})

const fileType = (file) => `${file?.type || ''}`.trim().toLowerCase()
const isImageFile = (file) => {
    const type = fileType(file)
    const name = fileName(file).toLowerCase()

    return type.startsWith('image/') || /\.(jpe?g|png|webp|gif|bmp)$/i.test(name)
}
const isPdfFile = (file) => fileType(file) === 'application/pdf' || fileName(file).toLowerCase().endsWith('.pdf')
const isVideoFile = (file) => fileType(file).startsWith('video/')
const filePreviewUrl = (file, thumbnail = false) => {
    if (!file?.id) return file?.thumbnail_url || file?.url || ''

    const url = route('auth.files.preview', file.id)
    return thumbnail ? `${url}${url.includes('?') ? '&' : '?'}thumbnail=1` : url
}
const openFilePreview = (file) => {
    selectedFile.value = file
    showPreviewModal.value = true
}
const closeFilePreview = () => {
    showPreviewModal.value = false
    selectedFile.value = null
}
const openFileInfo = (file) => {
    selectedFile.value = file
    showInfoModal.value = true
}
const closeFileInfo = () => {
    showInfoModal.value = false
    selectedFile.value = null
}
const previewFromInfo = (file) => {
    showInfoModal.value = false
    selectedFile.value = file
    showPreviewModal.value = true
}
const formatUploadedAt = (value) => {
    if (!value) return tx('files.unknown')

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value))
}
const filterStatusText = computed(() => {
    if (isFiltering.value) {
        return tx('files.refreshing')
    }

    if (lastFilesPage.value > 1 || lastFoldersPage.value > 1) {
        return tx('files.page_status', { foldersPage: currentFoldersPage.value, foldersLast: lastFoldersPage.value, filesPage: currentFilesPage.value, filesLast: lastFilesPage.value })
    }

    return hasActiveSearch.value ? tx('files.result_status', { folders: totalFolders.value, files: totalFiles.value }) : ''
})

const syncForms = () => {
    ;[uploadForm, folderForm].forEach((form) => {
        form.scope = scopeForm.scope
        form.club_id = scopeForm.club_id
        form.team_id = scopeForm.team_id
        form.event_id = scopeForm.event_id
    })
}

const scopePayload = (folderId = null) => ({
    scope: scopeForm.scope,
    club_id: scopeForm.club_id,
    team_id: scopeForm.team_id,
    event_id: scopeForm.event_id,
    folder_id: folderId || undefined,
    search: fileSearch.value,
    sort: itemSort.value,
    folder_sort: itemSort.value,
    file_sort: itemSort.value,
    per_page: itemsPerPage.value,
    folders_per_page: itemsPerPage.value,
    files_page: currentFilesPage.value,
    folders_page: currentFoldersPage.value,
})

let latestVisit = 0
const visitFileManager = (payload = {}, routerOptions = {}) => {
    const visit = ++latestVisit
    const { onStart, onFinish, ...rest } = routerOptions

    router.get(route('auth.files.index'), payload, {
        preserveState: false,
        preserveScroll: true,
        ...rest,
        onStart: () => {
            isFiltering.value = true
            onStart?.()
        },
        onFinish: () => {
            if (visit !== latestVisit) return
            isFiltering.value = false
            if (changingWorkspace.value) syncFromServer()
            onFinish?.()
        },
    })
}

const syncFromServer = () => {
    scopeForm.scope = props.scope?.type || 'user'
    scopeForm.club_id = props.scope?.club_id || null
    scopeForm.team_id = props.scope?.team_id || null
    scopeForm.event_id = props.scope?.event_id || null
    scopeForm.folder_id = props.scope?.folder_id || null
    fileSearch.value = props.search || ''
    itemSort.value = props.sort || props.file_sort || props.folder_sort || 'name-asc'
    itemsPerPage.value = normalizePageSize(props.per_page || props.folders_per_page)
    syncForms()
}

syncFromServer()

const changeScope = () => {
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
    scopeForm.club_id = scopeForm.scope === 'club' ? scopeForm.club_id || props.clubs[0]?.id : null
    scopeForm.team_id = scopeForm.scope === 'team' ? scopeForm.team_id || props.teams[0]?.id : null
    scopeForm.event_id = scopeForm.scope === 'event' ? scopeForm.event_id || props.events[0]?.id : null
    scopeForm.folder_id = null
    syncForms()
    const payload = scopePayload()
    payload.search = ''
    payload.files_page = 1
    payload.folders_page = 1
    visitFileManager(payload)
}

const openFolder = (folder) => {
    scopeForm.folder_id = folder?.id || null
    const payload = scopePayload(folder?.id)
    payload.files_page = 1
    payload.folders_page = 1
    visitFileManager(payload)
}

const openUploadModal = () => {
    uploadTarget.value = ['user', 'club', 'team', 'event'].includes(scopeForm.scope)
        ? scopeForm.scope
        : 'user'
    uploadClubId.value = uploadTarget.value === 'club' ? scopeForm.club_id : null
    uploadTeamId.value = uploadTarget.value === 'team' ? scopeForm.team_id : null
    uploadForm.reset('file', 'audience')
    uploadForm.clearErrors()
    showUploadModal.value = true
}

const closeUploadModal = () => {
    if (uploadProcessing.value) return

    showUploadModal.value = false
}

const selectUploadTarget = (target) => {
    uploadTarget.value = target
    if (target !== 'club') uploadClubId.value = null
    if (target !== 'team') uploadTeamId.value = null
}

const submitUpload = async () => {
    if (uploadProcessing.value || !uploadForm.file || !uploadTargetReady.value || (isStorageFull.value && uploadTarget.value === 'user')) return

    uploadForm.scope = uploadTarget.value
    uploadForm.club_id = uploadTarget.value === 'club' ? uploadClubId.value : null
    uploadForm.team_id = uploadTarget.value === 'team' ? uploadTeamId.value : null
    uploadForm.event_id = uploadTarget.value === 'event' ? scopeForm.event_id : null
    uploadForm.folder_id = uploadTarget.value === scopeForm.scope
        && (uploadTarget.value !== 'club' || uploadClubId.value === scopeForm.club_id)
        && (uploadTarget.value !== 'team' || uploadTeamId.value === scopeForm.team_id)
        ? props.currentFolder?.id || null
        : null
    const payload = new FormData()
    payload.append('scope', uploadForm.scope)
    payload.append('file', uploadForm.file)
    if (uploadForm.club_id) {
        payload.append('club_id', uploadForm.club_id)
        payload.append('audience', uploadForm.audience)
    }
    if (uploadForm.team_id) payload.append('team_id', uploadForm.team_id)
    if (uploadForm.event_id) payload.append('event_id', uploadForm.event_id)
    if (uploadForm.folder_id) payload.append('folder_id', uploadForm.folder_id)

    uploadProcessing.value = true
    uploadForm.clearErrors()
    try {
        const response = await window.axios.post(route('api.v1.uploads.store'), payload, {
            formFeedback: false,
            headers: { Accept: 'application/json' },
        })
        const uploaded = response.data?.data
        const usage = response.data?.meta?.storage_usage
        if (usage && storageUsage.value) Object.assign(storageUsage.value, usage)
        const matchesCurrentScope = uploadForm.scope === scopeForm.scope
            && (!uploadForm.club_id || Number(uploadForm.club_id) === Number(scopeForm.club_id))
            && (!uploadForm.team_id || Number(uploadForm.team_id) === Number(scopeForm.team_id))
            && (!uploadForm.event_id || Number(uploadForm.event_id) === Number(scopeForm.event_id))
            && (!uploadForm.folder_id || Number(uploadForm.folder_id) === Number(props.currentFolder?.id))
        if (uploaded?.id && matchesCurrentScope) {
            localFiles.value = [uploaded, ...localFiles.value.filter((file) => file.id !== uploaded.id)]
            localFilesTotal.value += 1
        }
        uploadForm.reset('file')
        showUploadModal.value = false
        if (fileInput.value) fileInput.value.value = ''
    } catch (error) {
        const errors = error?.response?.data?.errors || {}
        uploadForm.setError('file', errors.file?.[0] || error?.response?.data?.message || tx('files.action_failed'))
    } finally {
        uploadProcessing.value = false
    }
}

const selectUploadFile = () => {
    fileInput.value?.click()
}

const setUploadFile = (event) => {
    const file = event.target.files?.[0]
    event.target.value = ''
    if (!file) return
    uploadForm.clearErrors()
    uploadForm.file = null
    if (!file.size || file.size > 50 * 1024 * 1024) {
        uploadForm.setError('file', tx(file.size ? 'files.too_large' : 'files.empty_upload'))
        return
    }
    uploadForm.file = file
}

const createFolder = () => {
    syncForms()
    folderForm.parent_id = props.currentFolder?.id || null
    folderForm.post(route('auth.folders.store'), {
        preserveScroll: true,
        onSuccess: () => {
            folderForm.reset('name')
            showMobileActions.value = false
        },
    })
}

const openDeleteModal = (item, type = 'file') => {
    deleteTarget.value = item
    deleteType.value = type
    deleteConfirmation.value = ''
    showDeleteModal.value = true
}

const closeDeleteModal = () => {
    if (deleteProcessing.value) return

    showDeleteModal.value = false
    deleteTarget.value = null
    deleteType.value = 'file'
    deleteConfirmation.value = ''
}

const deleteFile = (file) => openDeleteModal(file, 'file')
const confirmDeleteFolder = (folder) => {
    openDeleteModal(folder, 'folder')
}

const deleteConfirmed = () => {
    if (!deleteTarget.value || !canConfirmDelete.value) return

    const deleteRoute = deleteType.value === 'folder'
        ? route('auth.folders.destroy', deleteTarget.value.id)
        : route('auth.files.destroy', deleteTarget.value.id)

    deleteProcessing.value = true
    router.delete(deleteRoute, {
        preserveScroll: true,
        onSuccess: () => { deleteProcessing.value = false; closeDeleteModal() },
            onFinish: () => { deleteProcessing.value = false },
    })
}

const openRename = (item, type = 'file') => {
    renameTarget.value = item
    renameType.value = type
    renameForm.name = type === 'folder' ? item.name : ''
    renameForm.display_name = type === 'file' ? fileName(item) : ''
    renameForm.audience = type === 'file' ? (item.audience || 'club_members') : 'club_members'
    showRenameModal.value = true
}

const submitRename = () => {
    if (!renameTarget.value) return

    const renameRoute = renameType.value === 'folder'
        ? route('auth.folders.update', renameTarget.value.id)
        : route('auth.files.update', renameTarget.value.id)

    renameForm.put(renameRoute, {
        preserveScroll: true,
        onSuccess: () => {
            showRenameModal.value = false
            renameTarget.value = null
            renameForm.reset('name', 'display_name')
        },
    })
}

const openShare = (item, type = 'file') => {
    itemToShare.value = item
    shareType.value = type
    shareForm.target_type = 'user'
    shareForm.target_id = ''
    friendSearch.value = ''
    showShareModal.value = true
}

const shareItem = () => {
    if (!itemToShare.value || !shareTargets.value.some(user => user.id === shareForm.target_id)) return

    const shareRoute = shareType.value === 'folder'
        ? route('auth.folders.share', itemToShare.value.id)
        : route('auth.files.share', itemToShare.value.id)

    shareForm.post(shareRoute, {
        preserveScroll: true,
        onSuccess: () => {
            showShareModal.value = false
            shareForm.reset('target_id')
        },
    })
}

const publicLinkBusy = ref(false)
const manualPublicLink = ref('')
const shareActor = computed(() => page.props.auth?.user?.id)
let shareRevision = 0
const clearFileShares = () => {
    shareRevision++
    manualPublicLink.value = ''
    publicLinkBusy.value = false
    showShareModal.value = false
    itemToShare.value = null
    shareForm.reset('target_id')
    friendSearch.value = ''
}
watch([shareActor, () => page.props.historyContext, () => props.scope], clearFileShares)
const publicLinkRequest = (file) => {
    const revision = ++shareRevision
    const current = () => revision === shareRevision && localFiles.value.includes(file)
    const headers = { Accept: 'application/json', 'X-Airmius-File-Actor': String(shareActor.value) }
    publicLinkBusy.value = true
    return {
        current,
        headers,
        failed(error) {
            if (!current()) return
            // A lost response can hide a completed action. Reconcile without issuing a second link.
            window.alert(error?.response?.data?.message || tx('files.action_failed'))
            router.reload({ only: ['files'] })
        },
        finish() {
            if (revision === shareRevision) publicLinkBusy.value = false
        },
    }
}
const copyPublicShareLink = async (file) => {
    if (publicLinkBusy.value || !file?.id || !fileRightAllowed(file, 'share')) return

    const request = publicLinkRequest(file)
    try {
        const response = await window.axios.post(route('api.v1.uploads.public-share', file.id), {
            expires_in_days: 7,
        }, {
            headers: request.headers,
        })
        if (!request.current()) return
        const url = response.data?.data?.url
        if (response.data?.data?.file_id !== file.id || !url || new URL(url).origin !== window.location.origin) {
            throw new Error('Invalid public share response.')
        }
        file.has_public_shares = true
        try {
            await navigator.clipboard.writeText(url)
        } catch {
            if (request.current()) manualPublicLink.value = url
        }
    } catch (error) {
        request.failed(error)
    } finally {
        request.finish()
    }
}

const revokePublicShareLinks = async (file) => {
    if (publicLinkBusy.value || !file?.id || !fileRightAllowed(file, 'share')) return

    const request = publicLinkRequest(file)
    try {
        const response = await window.axios.delete(route('api.v1.uploads.public-share.destroy', file.id), {
            headers: request.headers,
        })
        if (!request.current()) return
        if (response.data?.data?.file_id !== file.id || response.data?.data?.revoked !== true) {
            throw new Error('Unconfirmed public share revocation.')
        }
        file.has_public_shares = false
    } catch (error) {
        request.failed(error)
    } finally {
        request.finish()
    }
}

const formatSize = (size) => {
    if (!size) return ''
    if (size < 1024) return `${size} B`
    if (size < 1024 * 1024) return `${Math.round(size / 1024)} KB`
    return `${(size / 1024 / 1024).toFixed(1)} MB`
}

const formatStorage = (size) => {
    const value = Number(size || 0)

    if (value < 1024) return `${value} B`
    if (value < 1024 * 1024) return `${Math.round(value / 1024)} KB`
    if (value < 1024 * 1024 * 1024) return `${(value / 1024 / 1024).toFixed(1)} MB`

    return `${(value / 1024 / 1024 / 1024).toFixed(2)} GB`
}

const fileName = (file) => file.display_name || file.path.split('/').pop()
const contextLabel = (file) => file.event?.title || file.team?.name || file.club?.name || 'Privat'
const fileRight = (file, action) => file?.access_rights?.rights?.[action] || null
const fileRightAllowed = (file, action) => fileRight(file, action)?.allowed === true
const fileRightAudience = (file, action) => {
    const audience = fileRight(file, action)?.audience

    return audience ? tx(`files.rights.audience.${audience}`) : tx('files.unknown')
}

const clearSearch = () => {
    fileSearch.value = ''
    scheduleFilterRefresh(true)
}

onBeforeUnmount(() => {
    clearFileShares()
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer)
    }
})

const scheduleFilterRefresh = (immediate = false) => {
    if (searchDebounceTimer) {
        clearTimeout(searchDebounceTimer)
        searchDebounceTimer = null
    }

    if (immediate) {
        applyFilters()
        return
    }

    searchDebounceTimer = setTimeout(() => {
        applyFilters()
    }, SEARCH_DEBOUNCE_MS)
}

const applyFilters = () => {
    const payload = scopePayload()
    payload.files_page = 1
    payload.folders_page = 1

    visitFileManager(payload)
}

const applyFileSavedView = async (view) => {
    const configuration = view.configuration || {}
    const filters = configuration.filters || {}
    scopeForm.scope = ['user', 'club', 'team', 'event'].includes(filters.scope) ? filters.scope : 'user'
    scopeForm.club_id = filters.club_id || null
    scopeForm.team_id = filters.team_id || null
    scopeForm.event_id = filters.event_id || null
    scopeForm.folder_id = filters.folder_id || null
    fileSearch.value = configuration.query || ''
    itemSort.value = itemSortOptions.some((option) => option.value === configuration.sort) ? configuration.sort : 'name-asc'
    itemsPerPage.value = normalizePageSize(filters.per_page)
    syncForms()
    await nextTick()
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer)
    const payload = scopePayload(filters.folder_id || null)
    payload.files_page = 1
    payload.folders_page = 1
    visitFileManager(payload)
}

const saveFileView = async () => {
    const name = await promptDialog({
        title: t('search.save_view'),
        inputLabel: t('search.saved_view_name'),
        required: true,
        minLength: 1,
    })
    if (!name?.trim()) return
    await fileSavedViews.save(name.trim(), {
        query: fileSearch.value.trim(),
        sort: itemSort.value,
        filters: {
            scope: scopeForm.scope,
            club_id: scopeForm.club_id,
            team_id: scopeForm.team_id,
            event_id: scopeForm.event_id,
            folder_id: props.currentFolder?.id || scopeForm.folder_id || null,
            per_page: itemsPerPage.value,
        },
    })
}

onMounted(() => {
    void fileSavedViews.load()
})
watch(fileSearch, () => {
    scheduleFilterRefresh()
})

const goToFilesPage = (page) => {
    if (!filesPagination.value || page < 1 || page > lastFilesPage.value) return

    const payload = scopePayload()
    payload.files_page = page

    visitFileManager(payload)
}

const goToFoldersPage = (page) => {
    if (!foldersPagination.value || page < 1 || page > lastFoldersPage.value) return

    const payload = scopePayload()
    payload.folders_page = page

    visitFileManager(payload)
}

watch(() => props.search, (value) => {
    if (value !== fileSearch.value) {
        fileSearch.value = value || ''
    }
})

watch(() => props.scope, syncFromServer, { deep: true })
watch(() => props.files, () => {
    localFiles.value = initialFileItems()
    localFilesTotal.value = Number(props.files?.total ?? localFiles.value.length)
}, { deep: true })
watch(() => [props.sort, props.file_sort, props.folder_sort], ([sort, fileSort, folderSort]) => {
    const next = sort || fileSort || folderSort || 'name-asc'
    if (next !== itemSort.value) {
        itemSort.value = next
    }
})
watch(() => [props.per_page, props.folders_per_page], ([perPage, foldersPerPage]) => {
    const next = normalizePageSize(perPage || foldersPerPage)
    if (next !== itemsPerPage.value) {
        itemsPerPage.value = next
    }
})

watch(showDeleteModal, async (show) => {
    if (!show) return

    await nextTick()
    deleteConfirmationInputRef.value?.focus()
})

watch(showRenameModal, async (show) => {
    if (!show) return

    await nextTick()

    if (renameType.value === 'folder') {
        renameFolderInputRef.value?.focus()
        return
    }

    renameFileInputRef.value?.focus()
})

watch(showShareModal, async (show) => {
    if (!show) return

    await nextTick()

    shareTargetSelectRef.value?.focus()
})
</script>

<template>
    <AppLayout :title="tx('files.page_title')">
        <Head :title="tx('files.page_title')" />
        <input ref="fileInput" class="hidden" type="file" @change="setUploadFile">

        <div class="space-y-3">
            <div class="rounded-lg border border-border bg-card p-2 sm:p-3">
                <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                    <label class="text-sm">
                        <span class="mb-1 block text-secondary">{{ tx('files.scope_label') }}</span>
                        <select v-model="scopeForm.scope" class="h-10 w-full rounded-lg border border-border bg-inputBg px-3 text-primary" @change="changeScope">
                            <option v-for="option in scopeOptions" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                    </label>

                    <label v-if="scopeForm.scope === 'club'" class="text-sm">
                        <span class="mb-1 block text-secondary">Verein</span>
                        <select v-model="scopeForm.club_id" class="h-10 w-full rounded-lg border border-border bg-inputBg px-3 text-primary" @change="changeScope">
                            <option :value="null">{{ tx('files.select') }}</option>
                            <option v-for="club in clubs" :key="club.id" :value="club.id">{{ club.name }}</option>
                        </select>
                    </label>

                    <label v-if="scopeForm.scope === 'team'" class="text-sm">
                        <span class="mb-1 block text-secondary">Team</span>
                        <select v-model="scopeForm.team_id" class="h-10 w-full rounded-lg border border-border bg-inputBg px-3 text-primary" @change="changeScope">
                            <option :value="null">{{ tx('files.select') }}</option>
                            <option v-for="team in teams" :key="team.id" :value="team.id">{{ teamLabel(team) }}</option>
                        </select>
                    </label>

                    <label v-if="scopeForm.scope === 'event'" class="text-sm">
                        <span class="mb-1 block text-secondary">Event</span>
                        <select v-model="scopeForm.event_id" class="h-10 w-full rounded-lg border border-border bg-inputBg px-3 text-primary" @change="changeScope">
                            <option :value="null">{{ tx('files.select') }}</option>
                            <option v-for="event in events" :key="event.id" :value="event.id">{{ event.title }}</option>
                        </select>
                    </label>
                </div>
            </div>

            <AppLoadingState v-if="changingWorkspace" :label="tx('files.refreshing')" />
            <div v-else class="grid gap-3 md:grid-cols-[minmax(0,1fr)_260px] 2xl:grid-cols-[minmax(0,1fr)_300px]">
                <section class="order-2 min-w-0 rounded-lg border border-border bg-card md:order-1">
                    <div class="flex flex-col gap-3 border-b border-border p-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <h1 class="truncate text-lg font-semibold text-primary">{{ currentFolder?.name || tx('files.manager') }}</h1>
                                <div class="mt-1 flex flex-wrap gap-2 text-xs text-secondary">
                                    <span class="rounded-full border border-border px-2 py-1">{{ totalFolders }} {{ tx('files.folders') }}</span>
                                    <span class="rounded-full border border-border px-2 py-1">{{ totalFiles }} {{ tx('files.files') }}</span>
                                    <span v-if="currentFolder" class="max-w-full truncate rounded-full border border-border px-2 py-1">{{ currentFolder.name }}</span>
                                </div>
                            </div>

                            <div class="flex shrink-0 items-center gap-2 sm:justify-end">
                                <button
                                    v-if="capabilities.upload"
                                    type="button"
                                    class="hidden h-10 items-center gap-2 rounded-lg bg-buttonPrimary px-3 text-sm font-semibold text-buttonTextPrimary shadow-sm hover:opacity-90 disabled:opacity-50 md:inline-flex"
                                    :disabled="isFiltering"
                                    @click="openUploadModal"
                                >
                                    <i class="las la-cloud-upload-alt text-base"></i>
                                    {{ tx('files.upload') }}
                                </button>
                                <button
                                    type="button"
                                    class="grid h-10 w-10 place-items-center rounded-lg border border-border text-lg text-primary hover:bg-inputBg md:hidden"
                                    :class="{ 'bg-inputBg': showMobileFilters }"
                                    :aria-expanded="showMobileFilters"
                                    :aria-label="tx('files.search_sort')"
                                    @click="showMobileFilters = !showMobileFilters; showMobileActions = false"
                                >
                                    <i class="las la-sliders-h"></i>
                                </button>
                                <button
                                    v-if="capabilities.create_folder"
                                    type="button"
                                    class="grid h-10 w-10 place-items-center rounded-lg border border-border text-lg text-primary hover:bg-inputBg md:hidden"
                                    :aria-expanded="showMobileActions"
                                    :aria-label="tx('files.create_folder')"
                                    @click="showMobileActions = !showMobileActions; showMobileFilters = false"
                                >
                                    <i :class="showMobileActions ? 'las la-times' : 'las la-folder-plus'"></i>
                                </button>
                                <button
                                    v-if="capabilities.upload"
                                    type="button"
                                    class="grid h-10 w-10 place-items-center rounded-lg bg-buttonPrimary text-lg text-buttonTextPrimary shadow-sm disabled:opacity-50 md:hidden"
                                    :disabled="isFiltering"
                                    :aria-label="tx('files.upload')"
                                    @click="openUploadModal"
                                >
                                    <i class="las la-plus"></i>
                                </button>
                            </div>
                        </div>

                        <div v-if="showMobileActions && capabilities.create_folder" class="grid gap-2 rounded-lg border border-border bg-inputBg/40 p-2 md:hidden">
                            <form class="rounded-lg border border-border bg-card p-3" @submit.prevent="createFolder">
                                <h2 class="text-xs font-semibold uppercase tracking-wide text-secondary">{{ tx('files.create_folder') }}</h2>
                                <input v-model="folderForm.name" class="mt-3 h-11 w-full rounded-lg border border-border bg-inputBg px-3 text-sm text-primary" :placeholder="tx('files.folder_name')">
                                <AppLoadingState v-if="folderForm.processing" class="mt-2" :label="tx('files.folder_creating')" inline />
                                <AppButton
                                    type="submit"
                                    class="mt-2"
                                    block
                                    :loading="folderForm.processing"
                                    :disabled="folderForm.processing || !folderForm.name.trim()"
                                >
                                    {{ folderForm.processing ? tx('files.created') : tx('files.create') }}
                                </AppButton>
                            </form>
                        </div>

                        <div
                            :class="[
                                showMobileFilters ? 'grid' : 'hidden',
                                'w-full grid-cols-1 gap-2 md:grid md:grid-cols-2 xl:flex xl:flex-wrap xl:items-center xl:justify-end',
                            ]"
                        >
                            <div class="relative sm:col-span-2 xl:col-span-1">
                                <input
                                    v-model="fileSearch"
                                    class="h-10 w-full rounded-lg border border-border bg-inputBg px-3 text-sm text-primary xl:h-9 xl:w-44"
                                    :placeholder="tx('files.search_placeholder')"
                                    :disabled="isFiltering"
                                    :aria-label="tx('files.search_aria')"
                                    @keyup.enter="scheduleFilterRefresh(true)"
                                />
                                <button v-if="fileSearch" class="absolute right-2 top-1/2 -translate-y-1/2 text-xs text-secondary hover:text-primary" type="button" @click="clearSearch" :aria-label="tx('files.search_clear')">x</button>
                            </div>
                            <select
                                v-model="itemsPerPage"
                                class="h-10 w-full rounded-lg border border-border bg-inputBg px-3 text-sm text-primary xl:h-9 xl:w-36"
                                :aria-label="tx('files.per_page')"
                                :disabled="isFiltering"
                                @change="applyFilters"
                            >
                                <option v-for="pageSize in pageSizeOptions" :key="`page-size-${pageSize}`" :value="pageSize">
                                    {{ tx('files.per_page_option', { count: pageSize }) }}
                                </option>
                            </select>
                            <select
                                v-model="itemSort"
                                class="h-10 w-full rounded-lg border border-border bg-inputBg px-3 text-sm text-primary xl:h-9 xl:w-44"
                                :aria-label="tx('files.sort_aria')"
                                :disabled="isFiltering"
                                @change="applyFilters"
                            >
                                <option v-for="option in itemSortOptions" :key="`sort-${option.value}`" :value="option.value">
                                    {{ tx('files.sort_option', { value: option.label }) }}
                                </option>
                            </select>
                        </div>
                        <SavedViewBar
                            :views="fileSavedViews.views.value"
                            :loading="fileSavedViews.loading.value"
                            :error="fileSavedViews.error.value"
                            @apply="applyFileSavedView"
                            @save="saveFileView"
                            @remove="fileSavedViews.remove"
                            @renamed="fileSavedViews.replace"
                        />
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                            <button
                                v-if="currentFolder"
                                class="inline-flex h-10 items-center justify-center gap-2 rounded-lg border border-border px-3 text-sm font-semibold text-primary hover:bg-inputBg sm:h-9 sm:justify-start"
                                type="button"
                                :disabled="isFiltering"
                                @click="openFolder(currentFolder.parent)"
                                :aria-label="tx('files.parent_folder')"
                            >
                                <i class="las la-arrow-left"></i>
                                {{ tx('files.back') }}
                            </button>
                            <p v-if="filterStatusText" class="text-xs text-secondary" role="status" aria-live="polite">{{ filterStatusText }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,21rem),1fr))] gap-2 p-3">
                        <div
                            v-for="folder in activeFolders"
                            :key="folder.id"
                            class="group flex min-w-0 flex-wrap items-center justify-end gap-2 rounded-lg border border-border bg-inputBg/30 p-2 sm:border-transparent sm:bg-transparent sm:hover:border-border sm:hover:bg-inputBg"
                        >
                            <button
                                type="button"
                                class="flex min-w-0 flex-[1_1_10rem] items-center gap-3 rounded-lg p-1 text-start"
                                @click="openFolder(folder)"
                                :aria-label="tx('files.open_folder')"
                            >
                                <i class="las la-folder text-3xl text-readable-yellow"></i>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-semibold text-primary">{{ folder.name }}</p>
                                    <p class="truncate whitespace-nowrap text-xs text-secondary">{{ folder.files_count || 0 }} {{ tx('files.files') }}</p>
                                </div>
                            </button>
                            <button
                                type="button"
                                class="grid h-10 w-10 shrink-0 place-items-center rounded-lg text-secondary hover:bg-card sm:h-9 sm:w-9"
                                :disabled="isFiltering"
                                @click.stop="openShare(folder, 'folder')"
                                :title="tx('files.share')"
                                :aria-label="tx('files.share_folder')"
                            >
                                <i class="las la-share-alt"></i>
                            </button>
                            <button
                                type="button"
                                class="grid h-10 w-10 shrink-0 place-items-center rounded-lg text-secondary hover:bg-card sm:h-9 sm:w-9"
                                :disabled="isFiltering"
                                @click.stop="openRename(folder, 'folder')"
                                :title="tx('files.rename')"
                                :aria-label="tx('files.rename_folder')"
                            >
                                <i class="las la-pen"></i>
                            </button>
                            <button
                                type="button"
                                class="grid h-10 w-10 shrink-0 place-items-center rounded-lg text-secondary hover:bg-card sm:h-9 sm:w-9"
                                :disabled="isFiltering"
                                @click.stop="confirmDeleteFolder(folder)"
                                :title="tx('files.delete')"
                                :aria-label="tx('files.delete_folder')"
                            >
                                <i class="las la-trash"></i>
                            </button>
                        </div>

                        <div v-for="file in activeFiles" :key="file.id" class="group flex flex-wrap items-center gap-3 rounded-2xl border border-border bg-inputBg/20 p-3 transition hover:border-buttonPrimary/50 hover:bg-inputBg/40">
                            <button
                                type="button"
                                class="flex min-w-0 flex-[1_1_14rem] items-center gap-3 rounded-xl text-start"
                                :aria-label="tx('files.preview_file')"
                                @click="openFilePreview(file)"
                            >
                                <span class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-xl border border-border bg-card text-3xl text-secondary">
                                    <img
                                        v-if="isImageFile(file)"
                                        :src="filePreviewUrl(file, true)"
                                        :alt="fileName(file)"
                                        class="h-full w-full object-cover"
                                        loading="lazy"
                                    >
                                    <i v-else class="las la-file-alt"></i>
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold text-primary">{{ fileName(file) }}</span>
                                    <span class="mt-1 block truncate text-xs text-secondary">{{ file.type }} · {{ formatSize(file.size) }}</span>
                                </span>
                            </button>
                            <div class="flex w-full flex-wrap items-center justify-end gap-1 sm:w-auto">
                                <button
                                    type="button"
                                    class="grid h-10 w-10 shrink-0 place-items-center rounded-lg text-secondary hover:bg-card sm:h-9 sm:w-9"
                                    :disabled="isFiltering"
                                    :title="tx('files.info')"
                                    :aria-label="tx('files.info')"
                                    @click.stop="openFileInfo(file)"
                                >
                                    <i class="las la-ellipsis-v"></i>
                                </button>
                                <button
                                v-if="fileRightAllowed(file, 'share')"
                                    type="button"
                                    class="grid h-10 w-10 place-items-center rounded-lg text-secondary hover:bg-inputBg sm:h-9 sm:w-9"
                                    :disabled="isFiltering"
                                    @click="openShare(file)"
                                    :title="tx('files.share')"
                                    :aria-label="tx('files.share_file')"
                                >
                                    <i class="las la-share-alt"></i>
                                </button>
                                <button
                                    v-if="fileRightAllowed(file, 'share')"
                                    type="button"
                                    class="grid h-10 w-10 place-items-center rounded-lg text-secondary hover:bg-inputBg sm:h-9 sm:w-9"
                                    :disabled="isFiltering || publicLinkBusy"
                                    @click="copyPublicShareLink(file)"
                                    :title="tx('files.public_share_copy')"
                                    :aria-label="tx('files.public_share_copy')"
                                >
                                    <i class="las la-link"></i>
                                </button>
                                <button
                                    v-if="fileRightAllowed(file, 'share') && file.has_public_shares"
                                    type="button"
                                    class="grid h-10 w-10 place-items-center rounded-lg text-secondary hover:bg-inputBg sm:h-9 sm:w-9"
                                    :disabled="isFiltering || publicLinkBusy"
                                    @click="revokePublicShareLinks(file)"
                                    :title="tx('files.public_share_revoke')"
                                    :aria-label="tx('files.public_share_revoke')"
                                >
                                    <i class="las la-unlink"></i>
                                </button>
                                <button
                                    v-if="fileRightAllowed(file, 'edit')"
                                    type="button"
                                    class="grid h-10 w-10 place-items-center rounded-lg text-secondary hover:bg-inputBg sm:h-9 sm:w-9"
                                    :disabled="isFiltering"
                                    @click="openRename(file)"
                                    :title="tx('files.rename_file')"
                                    :aria-label="tx('files.rename_file')"
                                >
                                    <i class="las la-pen"></i>
                                </button>
                                <a v-if="fileRightAllowed(file, 'read')" :href="route('auth.files.download', file.id)" class="grid h-10 w-10 place-items-center rounded-lg text-secondary hover:bg-inputBg sm:h-9 sm:w-9" :title="tx('files.download')" :aria-label="tx('files.download_file')">
                                    <i class="las la-download"></i>
                                </a>
                                <button
                                    v-if="fileRightAllowed(file, 'delete')"
                                    type="button"
                                    class="grid h-10 w-10 place-items-center rounded-lg text-secondary hover:bg-inputBg sm:h-9 sm:w-9"
                                    :disabled="isFiltering"
                                    @click="deleteFile(file)"
                                    :title="tx('files.delete')"
                                    :aria-label="tx('files.delete_file')"
                                >
                                    <i class="las la-trash"></i>
                                </button>
                            </div>
                        </div>

                        <div v-if="!activeFiles.length && !activeFolders.length" class="col-span-full flex min-h-40 items-center justify-center p-4 text-center text-sm text-secondary">
                            {{ emptyStateText }}
                        </div>
                        <p v-if="activeFiles.length" class="col-span-full text-xs text-secondary">
                            {{ tx('files.range_files', { start: fileRangeStart, end: fileRangeEnd, total: totalFiles }) }}
                        </p>
                        <p v-if="activeFolders.length" class="col-span-full text-xs text-secondary">
                            {{ tx('files.range_folders', { start: folderRangeStart, end: folderRangeEnd, total: totalFolders }) }}
                        </p>

                        <div v-if="lastFoldersPage > 1" class="col-span-full flex flex-col gap-2 border-t border-border pt-2 sm:flex-row sm:items-center sm:justify-between">
                            <span class="text-xs text-secondary">{{ tx('files.folder_page', { current: currentFoldersPage, last: lastFoldersPage }) }}</span>
                            <div class="grid grid-cols-2 gap-2 sm:flex sm:items-center">
                                <button
                                    class="rounded-lg border border-border px-3 py-2 text-sm text-primary disabled:opacity-50"
                                    :disabled="currentFoldersPage <= 1"
                                    @click="goToFoldersPage(currentFoldersPage - 1)"
                                    type="button"
                                >
                                    {{ tx('files.back') }}
                                </button>
                                <button
                                    class="rounded-lg border border-border px-3 py-2 text-sm text-primary disabled:opacity-50"
                                    :disabled="currentFoldersPage >= lastFoldersPage"
                                    @click="goToFoldersPage(currentFoldersPage + 1)"
                                    type="button"
                                >
                                    {{ tx('files.next') }}
                                </button>
                            </div>
                        </div>

                        <div v-if="lastFilesPage > 1" class="col-span-full flex flex-col gap-2 border-t border-border pt-2 sm:flex-row sm:items-center sm:justify-between">
                            <span class="text-xs text-secondary">{{ tx('files.file_page', { current: currentFilesPage, last: lastFilesPage }) }}</span>
                            <div class="grid grid-cols-2 gap-2 sm:flex sm:items-center">
                                <button
                                    class="rounded-lg border border-border px-3 py-2 text-sm text-primary disabled:opacity-50"
                                    :disabled="currentFilesPage <= 1"
                                    @click="goToFilesPage(currentFilesPage - 1)"
                                    type="button"
                                >
                                    {{ tx('files.back') }}
                                </button>
                                <button
                                    class="rounded-lg border border-border px-3 py-2 text-sm text-primary disabled:opacity-50"
                                    :disabled="currentFilesPage >= lastFilesPage"
                                    @click="goToFilesPage(currentFilesPage + 1)"
                                    type="button"
                                >
                                    {{ tx('files.next') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <aside class="order-1 min-w-0 space-y-3 md:order-2">
                    <section v-if="storageUsage" class="hidden rounded-lg border border-border bg-card p-3 md:block">
                        <div class="flex items-start justify-between gap-3 md:items-center">
                            <div class="min-w-0">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-secondary">{{ tx('files.storage') }}</h2>
                        <p class="mt-0.5 text-base font-bold text-primary">{{ formatStorage(storageUsage.remaining_bytes) }} {{ tx('files.free') }}</p>
                            </div>
                            <span class="shrink-0 rounded-full border border-border px-2 py-1 text-xs font-semibold text-primary">
                                {{ storageUsage.plan_name }}
                            </span>
                        </div>
                        <div class="mt-3 h-2 rounded-full bg-inputBg">
                            <div
                                class="h-2 rounded-full bg-buttonPrimary"
                                :style="{ width: `${storageUsage.used_percent}%` }"
                            ></div>
                        </div>
                        <div class="mt-2 text-xs text-secondary md:flex md:items-center md:justify-between">
                            <span class="md:hidden">{{ tx('files.used_of_total', { used: formatStorage(storageUsage.used_bytes), limit: storageUsage.limit_gb }) }}</span>
                            <span class="hidden md:inline">{{ formatStorage(storageUsage.used_bytes) }} {{ tx('files.used') }}</span>
                            <span class="hidden md:inline">{{ storageUsage.limit_gb }} GB {{ tx('files.total') }}</span>
                        </div>
                    </section>

                    <section v-if="capabilities.upload" class="hidden rounded-lg border border-border bg-card p-4 md:block">
                        <div class="flex items-start gap-3">
                            <div class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-buttonPrimary/10 text-readable-accent">
                                <i class="las la-cloud-upload-alt text-xl"></i>
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-sm font-semibold text-primary">{{ tx('files.upload') }}</h2>
                                <p class="mt-1 text-xs leading-5 text-secondary">{{ tx('files.scope_label') }}: {{ uploadTargetLabel }}</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="mt-4 flex h-10 w-full items-center justify-center gap-2 rounded-lg bg-buttonPrimary px-3 text-sm font-semibold text-buttonTextPrimary shadow-sm hover:opacity-90 disabled:opacity-50"
                            :disabled="isFiltering"
                            @click="openUploadModal"
                        >
                            <i class="las la-plus"></i>
                            {{ tx('files.upload') }}
                        </button>
                        <p v-if="isStorageFull && scopeForm.scope === 'user'" class="mt-2 rounded-lg border border-warning/30 bg-warning/10 px-3 py-2 text-xs font-semibold text-readable-amber">
                            {{ tx('files.storage_full') }}
                        </p>
                    </section>

                    <form v-if="capabilities.create_folder" class="hidden rounded-lg border border-border bg-card p-3 md:block" @submit.prevent="createFolder">
                        <h2 class="text-sm font-semibold uppercase tracking-wide text-secondary">{{ tx('files.new_folder') }}</h2>
                        <input v-model="folderForm.name" class="mt-3 h-11 w-full rounded-lg border border-border bg-inputBg px-3 text-sm text-primary md:h-10" :placeholder="tx('files.folder_name')">
                        <AppLoadingState v-if="folderForm.processing" class="mt-2" :label="tx('files.folder_creating')" inline />
                        <AppButton
                            type="submit"
                            class="mt-2"
                            block
                            :loading="folderForm.processing"
                            :disabled="folderForm.processing || !folderForm.name.trim()"
                        >
                            {{ folderForm.processing ? tx('files.created') : tx('files.create') }}
                        </AppButton>
                    </form>
                </aside>
            </div>
        </div>

        <div
            v-if="storageUsage"
            class="fixed inset-x-3 bottom-3 z-40 rounded-lg border border-border bg-card/95 p-2 shadow-[0_-10px_24px_rgba(0,0,0,0.18)] backdrop-blur md:hidden"
        >
            <div class="flex items-center justify-between gap-3 text-xs">
                <span class="min-w-0 truncate font-semibold text-primary">
                    {{ tx('files.storage_mobile', { used: formatStorage(storageUsage.used_bytes), limit: storageUsage.limit_gb }) }}
                </span>
                <span class="shrink-0 rounded-full border border-border px-2 py-0.5 text-[11px] font-semibold text-secondary">
                    {{ formatStorage(storageUsage.remaining_bytes) }} {{ tx('files.free') }}
                </span>
            </div>
            <div class="mt-2 h-1.5 rounded-full bg-inputBg">
                <div
                    class="h-1.5 rounded-full bg-buttonPrimary"
                    :style="{ width: `${storageUsage.used_percent}%` }"
                ></div>
            </div>
        </div>
    </AppLayout>

    <Modal :show="showUploadModal" max-width="lg" @close="closeUploadModal">
        <form class="space-y-6 text-primary" @submit.prevent="submitUpload">
            <div class="flex items-start gap-3">
                <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-buttonPrimary/10 text-readable-accent">
                    <i class="las la-cloud-upload-alt text-2xl"></i>
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-readable-accent">{{ tx('files.upload') }}</p>
                    <h2 class="mt-1 text-xl font-bold">{{ tx('files.uploadTitle') }}</h2>
                    <p class="mt-1 text-sm leading-6 text-secondary">{{ tx('files.scope_label') }}: {{ uploadTargetLabel }}</p>
                </div>
            </div>

            <div>
                <p class="mb-2 text-sm font-semibold text-primary">{{ tx('files.scope_label') }}</p>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                    <button
                        v-for="target in [
                            { value: 'user', icon: 'las la-user', label: tx('files.scope.user') },
                            ...(clubs.length ? [{ value: 'club', icon: 'las la-building', label: tx('files.scope.club') }] : []),
                            ...(teams.length ? [{ value: 'team', icon: 'las la-users', label: tx('files.scope.team') }] : []),
                            ...(scopeForm.event_id ? [{ value: 'event', icon: 'las la-calendar-alt', label: tx('files.scope.event') }] : []),
                        ]"
                        :key="target.value"
                        type="button"
                        class="flex min-h-24 flex-col items-start justify-between rounded-2xl border p-3 text-left transition hover:border-buttonPrimary hover:bg-buttonPrimary/5"
                        :class="uploadTarget === target.value ? 'border-buttonPrimary bg-buttonPrimary/10 ring-2 ring-buttonPrimary/20' : 'border-border bg-inputBg/40'"
                        @click="selectUploadTarget(target.value)"
                    >
                        <i :class="[target.icon, uploadTarget === target.value ? 'text-readable-accent' : 'text-secondary']" class="text-xl"></i>
                        <span class="text-sm font-semibold">{{ target.label }}</span>
                    </button>
                </div>
            </div>

            <label v-if="uploadTarget === 'club'" class="block text-sm">
                <span class="mb-1 block text-secondary">{{ tx('files.scope.club') }}</span>
                <select v-model="uploadClubId" class="h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-primary">
                    <option :value="null">{{ tx('files.select') }}</option>
                    <option v-for="club in clubs" :key="club.id" :value="club.id">{{ club.name }}</option>
                </select>
            </label>

            <label v-if="uploadTarget === 'club'" class="block text-sm">
                <span class="mb-1 block text-secondary">{{ tx('files.audience_label') }}</span>
                <select v-model="uploadForm.audience" class="h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-primary">
                    <option value="club_members">{{ tx('files.audience_members') }}</option>
                    <option value="board">{{ tx('files.audience_board') }}</option>
                </select>
                <span class="mt-1 block text-xs text-secondary">{{ tx('files.audience_help') }}</span>
            </label>

            <label v-if="uploadTarget === 'team'" class="block text-sm">
                <span class="mb-1 block text-secondary">{{ tx('files.scope.team') }}</span>
                <select v-model="uploadTeamId" class="h-11 w-full rounded-xl border border-border bg-inputBg px-3 text-primary">
                    <option :value="null">{{ tx('files.select') }}</option>
                    <option v-for="team in teams" :key="team.id" :value="team.id">{{ teamLabel(team) }}</option>
                </select>
            </label>

            <div class="rounded-2xl border border-dashed border-buttonPrimary/50 bg-buttonPrimary/5 p-4">
                <button
                    type="button"
                    class="flex min-h-20 w-full flex-col items-center justify-center gap-2 rounded-xl border border-border bg-card px-4 text-center hover:border-buttonPrimary"
                    :disabled="uploadProcessing"
                    @click="selectUploadFile"
                >
                    <i class="las la-paperclip text-2xl text-readable-accent"></i>
                    <span class="max-w-full truncate text-sm font-semibold">{{ uploadFileName }}</span>
                    <span class="text-xs text-secondary">{{ tx('files.choose_file') }}</span>
                </button>
                <p v-if="isStorageFull && uploadTarget === 'user'" class="mt-3 rounded-xl border border-warning/30 bg-warning/10 px-3 py-2 text-xs font-semibold text-readable-amber">
                    {{ tx('files.storage_full') }}
                </p>
                <p v-if="uploadForm.errors.file || uploadForm.errors.general" role="alert" class="mt-3 rounded-xl border border-error/30 bg-error/10 px-3 py-2 text-xs font-semibold text-readable-red">
                    {{ uploadForm.errors.file || uploadForm.errors.general }}
                </p>
                <AppLoadingState v-if="uploadProcessing" class="mt-3" :label="tx('files.upload_running')" inline />
            </div>

            <div class="flex gap-3">
                <button type="button" class="flex-1 rounded-xl border border-border px-4 py-3 text-sm font-semibold text-primary hover:bg-inputBg" :disabled="uploadProcessing" @click="closeUploadModal">
                    {{ tx('files.cancel') }}
                </button>
                <AppButton
                    type="submit"
                    class="flex-1"
                    :loading="uploadProcessing"
                    :disabled="uploadProcessing || !uploadForm.file || !uploadTargetReady || (isStorageFull && uploadTarget === 'user')"
                >
                    {{ uploadProcessing ? tx('files.uploading') : tx('files.upload') }}
                </AppButton>
            </div>
        </form>
    </Modal>

    <Modal :show="showDeleteModal" max-width="md" @close="closeDeleteModal">
        <div class="space-y-5 text-primary">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wide text-readable-red">{{ tx('files.delete_final') }}</p>
                <h2 class="mt-1 text-lg font-bold">
                    {{ deleteType === 'folder' ? tx('files.delete_folder') : tx('files.delete_file') }}
                </h2>
                <p class="mt-2 text-sm text-secondary">
                    {{ deleteType === 'folder' ? tx('files.delete_folder_message') : tx('files.delete_file_message') }}
                </p>
            </div>

            <div class="rounded-lg border border-error/30 bg-error/10 p-3 text-sm text-primary">
                <span class="font-semibold">{{ deleteTargetName }}</span>
            </div>

            <label class="block text-sm">
                <span class="mb-1 block text-secondary">{{ tx('files.delete_confirmation_hint') }}</span>
            <input
                ref="deleteConfirmationInputRef"
                v-model="deleteConfirmation"
                class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"
                autocomplete="off"
                :placeholder="tx('files.delete_word')"
                @keyup.enter="deleteConfirmed"
                >
            </label>

            <div class="flex gap-3">
                <button type="button" class="flex-1 rounded-lg border border-border px-4 py-2 text-primary hover:bg-inputBg" @click="closeDeleteModal">{{ tx('files.cancel') }}</button>
                <button
                    type="button"
                    class="flex-1 rounded-lg bg-red-600 px-4 py-2 font-semibold text-white hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-50 hover:text-white"
                    :disabled="!canConfirmDelete || deleteProcessing"
                    @click="deleteConfirmed"
                >
                    {{ deleteProcessing ? tx('files.deleting') : tx('files.delete_final') }}
                </button>
            </div>
        </div>
    </Modal>

    <Modal :show="showRenameModal" max-width="md" @close="showRenameModal = false">
        <form class="space-y-4 text-primary" @submit.prevent="submitRename">
            <h2 class="text-lg font-bold">{{ renameType === 'folder' ? tx('files.folder') : tx('files.file') }} {{ tx('files.rename') }}</h2>
            <input
                v-if="renameType === 'folder'"
                v-model="renameForm.name"
                ref="renameFolderInputRef"
                class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"
                :placeholder="tx('files.folder_name')"
            >
            <input
                v-else
                v-model="renameForm.display_name"
                ref="renameFileInputRef"
                class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"
                :placeholder="tx('files.file_name')"
            >
            <label v-if="renameType === 'file' && renameTarget?.club_id" class="block text-sm">
                <span class="mb-1 block text-secondary">{{ tx('files.audience_label') }}</span>
                <select v-model="renameForm.audience" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary">
                    <option value="club_members">{{ tx('files.audience_members') }}</option>
                    <option value="board">{{ tx('files.audience_board') }}</option>
                </select>
            </label>
            <div class="flex gap-3">
                <button type="button" class="flex-1 rounded-lg bg-gray-500 py-2 text-white hover:bg-gray-600" @click="showRenameModal = false">{{ tx('files.cancel') }}</button>
                <button
                    type="submit"
                    :disabled="renameForm.processing || (renameType === 'folder' ? !renameForm.name.trim() : !renameForm.display_name.trim())"
                    class="flex-1 rounded-lg bg-buttonPrimary py-2 text-buttonTextPrimary disabled:opacity-50"
                >
                    {{ tx('files.save') }}
                </button>
            </div>
        </form>
    </Modal>

    <Modal :show="showShareModal" max-width="md" @close="showShareModal = false">
        <div class="space-y-4 text-primary">
            <h2 class="text-lg font-bold">{{ shareType === 'folder' ? tx('files.folder') : tx('files.file') }} {{ tx('files.share') }}</h2>
            <p class="rounded-lg border border-border bg-inputBg px-3 py-2 text-sm text-secondary">{{ tx('files.internal_share_only') }}</p>
            <input v-model="friendSearch" class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary" :placeholder="tx('files.friend_search')" :aria-label="tx('files.friend_search')">
            <select
                v-model="shareForm.target_id"
                ref="shareTargetSelectRef"
                :aria-label="tx('files.select')"
                class="w-full rounded-lg border border-border bg-inputBg px-3 py-2 text-primary"
            >
                <option value="">{{ tx('files.select') }}</option>
                <option v-for="target in shareTargets" :key="target.id" :value="target.id">
                    {{ target.name }}
                </option>
            </select>
            <button
                type="button"
                :disabled="shareForm.processing || !shareForm.target_id"
                class="w-full rounded-lg bg-buttonPrimary py-2 text-buttonTextPrimary disabled:opacity-50"
                @click="shareItem"
            >
                {{ tx('files.share') }}
            </button>
        </div>
    </Modal>

    <Modal :show="Boolean(manualPublicLink)" max-width="md" @close="manualPublicLink = ''">
        <div class="space-y-4 text-primary">
            <h2 class="pe-10 text-lg font-bold">{{ tx('files.public_link') }}</h2>
            <p class="text-sm text-secondary">{{ tx('files.copy_manually') }}</p>
            <input :value="manualPublicLink" :aria-label="tx('files.public_link')" readonly dir="ltr"
                class="w-full rounded-xl border border-border bg-inputBg px-3 py-3" @focus="$event.target.select()" @click="$event.target.select()" />
            <button type="button" class="rounded-xl border border-border px-4 py-2.5 font-semibold hover:bg-inputBg" @click="manualPublicLink = ''">
                {{ tx('files.close') }}
            </button>
        </div>
    </Modal>

    <Modal :show="showPreviewModal" max-width="xl" @close="closeFilePreview">
        <div v-if="selectedFile" class="space-y-4 text-primary">
            <div class="flex items-start justify-between gap-3 pe-10">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">{{ tx('files.preview') }}</p>
                    <h2 class="mt-1 truncate text-xl font-bold">{{ fileName(selectedFile) }}</h2>
                    <p class="mt-1 text-sm text-secondary">{{ selectedFile.type }} · {{ formatSize(selectedFile.size) }}</p>
                </div>
            </div>

            <div class="overflow-hidden rounded-2xl border border-border bg-inputBg/40">
                <img
                    v-if="isImageFile(selectedFile)"
                    :src="filePreviewUrl(selectedFile)"
                    :alt="fileName(selectedFile)"
                    class="max-h-[68vh] w-full object-contain"
                >
                <video
                    v-else-if="isVideoFile(selectedFile)"
                    :src="filePreviewUrl(selectedFile)"
                    class="max-h-[68vh] w-full"
                    controls
                ></video>
                <iframe
                    v-else-if="isPdfFile(selectedFile)"
                    :src="filePreviewUrl(selectedFile)"
                    class="h-[68vh] w-full"
                    :title="fileName(selectedFile)"
                ></iframe>
                <div v-else class="flex min-h-56 flex-col items-center justify-center gap-3 p-6 text-center text-secondary">
                    <i class="las la-file-alt text-5xl text-readable-accent"></i>
                    <p class="text-sm">{{ tx('files.preview_unavailable') }}</p>
                </div>
            </div>

            <div class="flex flex-wrap gap-2">
                <a :href="route('auth.files.download', selectedFile.id)" class="inline-flex items-center gap-2 rounded-xl bg-buttonPrimary px-4 py-2.5 text-sm font-semibold text-buttonTextPrimary hover:opacity-90">
                    <i class="las la-download"></i>
                    {{ tx('files.download') }}
                </a>
                <button type="button" class="inline-flex items-center gap-2 rounded-xl border border-border px-4 py-2.5 text-sm font-semibold text-primary hover:bg-inputBg" @click="openFileInfo(selectedFile); showPreviewModal = false">
                    <i class="las la-info-circle"></i>
                    {{ tx('files.info') }}
                </button>
            </div>
        </div>
    </Modal>

    <Modal :show="showInfoModal" max-width="md" @close="closeFileInfo">
        <div v-if="selectedFile" class="space-y-5 text-primary">
            <div class="flex items-start gap-3">
                <div class="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-buttonPrimary/10 text-readable-accent">
                    <i class="las la-info-circle text-2xl"></i>
                </div>
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wide text-readable-accent">{{ tx('files.info') }}</p>
                    <h2 class="mt-1 truncate text-xl font-bold">{{ fileName(selectedFile) }}</h2>
                </div>
            </div>

            <dl class="divide-y divide-border rounded-2xl border border-border bg-inputBg/30 px-4">
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-sm text-secondary">{{ tx('files.type') }}</dt>
                    <dd class="text-right text-sm font-semibold text-primary">{{ selectedFile.type || tx('files.unknown') }}</dd>
                </div>
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-sm text-secondary">{{ tx('files.size') }}</dt>
                    <dd class="text-right text-sm font-semibold text-primary">{{ formatSize(selectedFile.size) }}</dd>
                </div>
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-sm text-secondary">{{ tx('files.uploaded_at') }}</dt>
                    <dd class="text-right text-sm font-semibold text-primary">{{ formatUploadedAt(selectedFile.created_at) }}</dd>
                </div>
                <div class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-sm text-secondary">{{ tx('files.location') }}</dt>
                    <dd class="text-right text-sm font-semibold text-primary">{{ contextLabel(selectedFile) }}</dd>
                </div>
                <div v-if="selectedFile.club_id" class="flex items-start justify-between gap-4 py-3">
                    <dt class="text-sm text-secondary">{{ tx('files.audience_label') }}</dt>
                    <dd class="text-right text-sm font-semibold text-primary">{{ tx(selectedFile.audience === 'board' ? 'files.audience_board' : 'files.audience_members') }}</dd>
                </div>
            </dl>

            <section v-if="selectedFile.access_rights" class="space-y-3 rounded-2xl border border-border bg-inputBg/30 p-4">
                <div>
                    <h3 class="text-sm font-semibold text-primary">{{ tx('files.rights.title') }}</h3>
                    <p class="mt-1 text-xs text-secondary">{{ tx('files.rights.subtitle') }}</p>
                </div>
                <div class="grid gap-2 sm:grid-cols-2">
                    <div
                        v-for="right in rightsRows"
                        :key="right.key"
                        class="rounded-xl border border-border bg-card/70 p-3"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="flex items-center gap-2 text-sm font-semibold text-primary">
                                <i :class="['las', right.icon, 'text-readable-accent']"></i>
                                {{ tx(right.label) }}
                            </span>
                            <span
                                :class="fileRightAllowed(selectedFile, right.key) ? 'bg-emerald-500/15 text-readable-emerald' : 'bg-red-500/15 text-readable-red'"
                                class="rounded-full px-2 py-1 text-[11px] font-semibold"
                            >
                                {{ fileRightAllowed(selectedFile, right.key) ? tx('files.rights.allowed') : tx('files.rights.not_allowed') }}
                            </span>
                        </div>
                        <p class="mt-2 text-xs leading-5 text-secondary">{{ fileRightAudience(selectedFile, right.key) }}</p>
                    </div>
                </div>
            </section>

            <div class="flex gap-3">
                <button type="button" class="flex-1 rounded-xl border border-border px-4 py-2.5 text-sm font-semibold text-primary hover:bg-inputBg" @click="closeFileInfo">{{ tx('files.cancel') }}</button>
                <button type="button" class="flex-1 rounded-xl bg-buttonPrimary px-4 py-2.5 text-sm font-semibold text-buttonTextPrimary hover:opacity-90" @click="previewFromInfo(selectedFile)">{{ tx('files.preview') }}</button>
            </div>
        </div>
    </Modal>
</template>
