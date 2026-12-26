@extends('admin.layout.app')

@section('content')
<div class="p-6 md:p-8 max-w-[1600px] mx-auto">

    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6">
        <div class="flex items-center space-x-3 mb-4 md:mb-0">
            <a href="{{ route('admin.customer.index') }}" class="p-2 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-lg transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
            </a>
            <div>
                <h2 class="text-2xl font-bold text-gray-800 tracking-tight">AI Smart Registration (Multi-Slip)</h2>
                <p class="text-xs text-gray-500 mt-0.5">Select one or multiple slip images to scan, review customers with their family members, and save all to the database.</p>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">

        <!-- Left Column: Multi-image Uploader & Active Preview -->
        <div class="lg:col-span-5 space-y-4 lg:sticky lg:top-6">
            <div class="bg-white rounded-xl shadow-md border border-gray-100 p-5 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-gray-700 uppercase tracking-wider flex items-center">
                        <svg class="w-4 h-4 mr-1.5 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                        Source Document Slips
                    </h3>
                    <div id="slipControls" class="hidden flex items-center space-x-2">
                        <button type="button" id="addMoreSlipsBtn" class="px-2.5 py-1 text-xs font-semibold text-purple-700 bg-purple-50 hover:bg-purple-100 rounded-lg border border-purple-200 transition">
                            + Add More
                        </button>
                        <button type="button" id="clearAllSlipsBtn" class="px-2.5 py-1 text-xs font-semibold text-red-600 bg-red-50 hover:bg-red-100 rounded-lg border border-red-200 transition">
                            Clear All
                        </button>
                    </div>
                </div>

                <input type="file" id="scanFileInp" accept="image/*" multiple class="hidden">

                <!-- Dropzone -->
                <div id="dropzone" class="border-2 border-dashed border-gray-300 hover:border-purple-500 rounded-xl p-8 text-center cursor-pointer transition bg-gray-50 flex flex-col items-center justify-center min-h-[200px]">
                    <svg class="h-10 w-10 text-gray-400 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/></svg>
                    <p class="text-sm font-semibold text-gray-700">Click to select or drag multiple slip images</p>
                    <p class="text-xs text-gray-400 mt-1">PNG, JPG or JPEG — select one or many slips at once</p>
                </div>

                <!-- Scan Progress Bar -->
                <div id="scanProgressWrap" class="hidden bg-purple-50 border border-purple-200 rounded-xl p-4 space-y-2">
                    <div class="flex items-center justify-between text-xs font-semibold text-purple-900">
                        <span id="scanProgressText" class="flex items-center">
                            <span id="scanSpinner" class="inline-block animate-spin rounded-full h-3.5 w-3.5 border-2 border-purple-600 border-t-transparent mr-2"></span>
                            Preparing scan...
                        </span>
                        <span id="scanProgressCount">0 / 0</span>
                    </div>
                    <div class="w-full bg-purple-200 rounded-full h-2 overflow-hidden">
                        <div id="scanProgressBar" class="bg-purple-600 h-2 rounded-full transition-all duration-300" style="width: 0%"></div>
                    </div>
                </div>

                <!-- Active Large Image Preview -->
                <div id="previewContainer" class="hidden border border-gray-200 rounded-xl overflow-hidden bg-gray-900 flex items-center justify-center max-h-[420px] p-2 relative group shadow-inner">
                    <span id="activePreviewLabel" class="absolute top-3 left-3 bg-black/70 text-white text-xs font-semibold px-2.5 py-1 rounded-md"></span>
                    <img id="scannedImagePreview" src="" alt="Slip Document Viewport" class="max-h-[400px] w-full object-contain rounded">
                </div>

                <!-- Thumbnail Queue Grid -->
                <div id="thumbnailSection" class="hidden space-y-2">
                    <p class="text-[11px] font-bold text-gray-500 uppercase tracking-wider">Selected Slips (click to preview &amp; edit)</p>
                    <div id="thumbnailGrid" class="grid grid-cols-3 sm:grid-cols-4 lg:grid-cols-3 gap-2.5 max-h-[260px] overflow-y-auto pr-1"></div>
                </div>
            </div>
        </div>

        <!-- Right Column: Multi-Customer Form -->
        <div class="lg:col-span-7">
            <form id="multiCustomerForm" action="{{ route('admin.customer.store-multiple') }}" method="POST" class="bg-white rounded-xl shadow-md border border-gray-100 overflow-hidden">
                @csrf

                <div class="bg-gray-50 px-6 py-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center space-x-2">
                        <h3 class="text-sm font-bold text-gray-700 uppercase tracking-wider">Scanned Customers</h3>
                        <span id="customerCountBadge" class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-purple-100 text-purple-700">0</span>
                        <span id="totalFamilyBadge" class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-100 text-blue-700">0 Family</span>
                    </div>
                    <button type="button" id="addEmptyCustomerBtn" class="inline-flex items-center px-3 py-1.5 border border-gray-300 text-xs font-semibold rounded-lg text-gray-700 bg-white hover:bg-gray-100 transition">
                        <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        Add Manual Record
                    </button>
                </div>

                <div class="p-6 space-y-5">
                    @if($errors->any())
                        <div class="bg-red-50 border border-red-200 text-red-700 rounded-lg p-4 text-sm">
                            <p class="font-semibold mb-1">Please fix the following errors:</p>
                            <ul class="list-disc list-inside space-y-0.5">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div id="customersEmptyState" class="border-2 border-dashed border-gray-200 rounded-xl p-10 text-center bg-gray-50">
                        <svg class="w-10 h-10 text-gray-300 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <p class="text-sm font-semibold text-gray-600">No slips scanned yet</p>
                        <p class="text-xs text-gray-400 mt-1">Select one or more slip images on the left to automatically extract customers and family members.</p>
                    </div>

                    <div id="customersContainer" class="space-y-4"></div>
                </div>

                <div class="bg-gray-50 px-6 py-4 border-t border-gray-100 flex flex-wrap justify-between items-center gap-3">
                    <p id="submitHint" class="text-xs text-gray-500">Ready to review and save.</p>
                    <div class="flex space-x-3">
                        <a href="{{ route('admin.customer.index') }}" class="px-5 py-2.5 border border-gray-300 rounded-lg text-sm font-medium text-gray-700 bg-white hover:bg-gray-50 transition">Cancel</a>
                        <button type="submit" id="saveAllBtn" disabled class="px-5 py-2.5 border border-transparent rounded-lg text-sm font-medium text-white bg-green-600 hover:bg-green-700 disabled:bg-gray-300 disabled:cursor-not-allowed shadow-sm transition">
                            Save All Customers (0)
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const dropzone = document.getElementById('dropzone');
    const fileInp = document.getElementById('scanFileInp');
    const slipControls = document.getElementById('slipControls');
    const addMoreSlipsBtn = document.getElementById('addMoreSlipsBtn');
    const clearAllSlipsBtn = document.getElementById('clearAllSlipsBtn');
    const previewContainer = document.getElementById('previewContainer');
    const activePreviewLabel = document.getElementById('activePreviewLabel');
    const imgPreview = document.getElementById('scannedImagePreview');
    const thumbnailSection = document.getElementById('thumbnailSection');
    const thumbnailGrid = document.getElementById('thumbnailGrid');
    const scanProgressWrap = document.getElementById('scanProgressWrap');
    const scanProgressText = document.getElementById('scanProgressText');
    const scanProgressCount = document.getElementById('scanProgressCount');
    const scanProgressBar = document.getElementById('scanProgressBar');
    const scanSpinner = document.getElementById('scanSpinner');

    const customersContainer = document.getElementById('customersContainer');
    const customersEmptyState = document.getElementById('customersEmptyState');
    const customerCountBadge = document.getElementById('customerCountBadge');
    const totalFamilyBadge = document.getElementById('totalFamilyBadge');
    const addEmptyCustomerBtn = document.getElementById('addEmptyCustomerBtn');
    const saveAllBtn = document.getElementById('saveAllBtn');
    const submitHint = document.getElementById('submitHint');
    const multiCustomerForm = document.getElementById('multiCustomerForm');

    const scanUrl = '{{ route("admin.customer.scan-card") }}';
    const csrfToken = '{{ csrf_token() }}';

    // State
    let nextCustomerIdx = 0;
    let slips = []; // { id, file, dataUrl, status: 'pending'|'scanning'|'done'|'error', error, customerCardEl, thumbEl, label }
    let activeSlipId = null;
    let activeCardEl = null;
    let isScanning = false;
    let scanQueue = [];

    function escapeHtml(value) {
        if (value === null || value === undefined) return '';
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function normalizeGender(value) {
        if (!value) return '';
        const g = String(value).trim().toLowerCase();
        if (g === 'm' || g === 'male') return 'male';
        if (g === 'f' || g === 'female') return 'female';
        if (g === 'other') return 'other';
        return '';
    }

    function normalizeDate(value) {
        if (!value) return '';
        const str = String(value).trim();
        if (/^\d{4}-\d{2}-\d{2}$/.test(str)) {
            return str;
        }
        const dmy = str.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/);
        if (dmy) {
            const day = dmy[1].padStart(2, '0');
            const month = dmy[2].padStart(2, '0');
            return `${dmy[3]}-${month}-${day}`;
        }
        return '';
    }

    function updateCounters() {
        const customerCards = customersContainer.querySelectorAll('.customer-card');
        const customerCount = customerCards.length;
        const familyCount = customersContainer.querySelectorAll('.family-member-card').length;

        customerCountBadge.textContent = customerCount;
        totalFamilyBadge.textContent = `${familyCount} Family`;
        customersEmptyState.classList.toggle('hidden', customerCount > 0);
        saveAllBtn.textContent = `Save All Customers (${customerCount})`;
        saveAllBtn.disabled = customerCount === 0 || isScanning;

        if (isScanning) {
            submitHint.textContent = 'Scanning in progress. Save will unlock when finished.';
        } else if (customerCount === 0) {
            submitHint.textContent = 'Upload one or more slips to begin.';
        } else {
            submitHint.textContent = `${customerCount} customer record(s) and ${familyCount} family member(s) ready to save.`;
        }

        const hasSlips = slips.length > 0;
        dropzone.classList.toggle('hidden', hasSlips);
        slipControls.classList.toggle('hidden', !hasSlips);
        thumbnailSection.classList.toggle('hidden', !hasSlips);
        if (!hasSlips) {
            previewContainer.classList.add('hidden');
            scanProgressWrap.classList.add('hidden');
            activeSlipId = null;
        }

        // Update per-card family badges
        customerCards.forEach(card => {
            const count = card.querySelectorAll('.family-member-card').length;
            const badge = card.querySelector('.card-family-badge');
            const emptyState = card.querySelector('.family-empty-state');
            if (badge) badge.textContent = `${count} Family`;
            if (emptyState) emptyState.classList.toggle('hidden', count > 0);
        });
    }

    function updateProgressUI() {
        if (slips.length === 0) {
            scanProgressWrap.classList.add('hidden');
            return;
        }

        const finished = slips.filter(s => s.status === 'done' || s.status === 'error').length;
        const failed = slips.filter(s => s.status === 'error').length;
        const pct = Math.round((finished / slips.length) * 100);

        scanProgressWrap.classList.remove('hidden');
        scanProgressCount.textContent = `${finished} / ${slips.length}`;
        scanProgressBar.style.width = `${pct}%`;

        if (isScanning) {
            scanSpinner.classList.remove('hidden');
            scanProgressBar.className = 'bg-purple-600 h-2 rounded-full transition-all duration-300';
            scanProgressText.lastChild.textContent = ` Scanning slip ${Math.min(finished + 1, slips.length)} of ${slips.length}...`;
        } else {
            scanSpinner.classList.add('hidden');
            if (failed > 0) {
                scanProgressBar.className = 'bg-amber-500 h-2 rounded-full transition-all duration-300';
                scanProgressText.lastChild.textContent = ` Finished with ${failed} failed slip(s). Click retry on failed slips.`;
            } else {
                scanProgressBar.className = 'bg-green-600 h-2 rounded-full transition-all duration-300';
                scanProgressText.lastChild.textContent = ` All ${slips.length} slip(s) scanned successfully!`;
            }
        }
    }

    function setCardCollapsed(cardEl, collapsed) {
        const body = cardEl.querySelector('.customer-card-body');
        const toggleText = cardEl.querySelector('.toggle-label');
        if (!body) return;
        body.classList.toggle('hidden', collapsed);
        if (toggleText) toggleText.textContent = collapsed ? 'Expand' : 'Collapse';
    }

    function selectSlip(slipId, scrollCard = false) {
        activeSlipId = slipId;
        const slip = slips.find(s => s.id === slipId);

        slips.forEach(s => {
            if (s.thumbEl) {
                s.thumbEl.classList.toggle('ring-2', s.id === slipId);
                s.thumbEl.classList.toggle('ring-purple-600', s.id === slipId);
                s.thumbEl.classList.toggle('border-purple-600', s.id === slipId);
            }
        });

        if (slip) {
            previewContainer.classList.remove('hidden');
            imgPreview.src = slip.dataUrl;
            activePreviewLabel.textContent = slip.label;

            if (slip.customerCardEl) {
                highlightCard(slip.customerCardEl, scrollCard);
            }
        }
    }

    function highlightCard(cardEl, scrollIntoView = false) {
        if (activeCardEl && activeCardEl !== cardEl) {
            activeCardEl.classList.remove('ring-2', 'ring-purple-500', 'border-purple-400');
        }
        activeCardEl = cardEl;
        cardEl.classList.add('ring-2', 'ring-purple-500', 'border-purple-400');
        if (scrollIntoView) {
            setCardCollapsed(cardEl, false);
            cardEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    function addFamilyMemberRow(cardEl, member = {}) {
        const cIdx = cardEl.dataset.customerIdx;
        const nextFIdx = parseInt(cardEl.dataset.nextFamilyIdx || '0', 10);
        cardEl.dataset.nextFamilyIdx = nextFIdx + 1;

        const container = cardEl.querySelector('.family-members-container');
        if (!container) return;

        const rawDate = member.date_of_birth || member.age_or_dob || '';
        const dobValue = normalizeDate(rawDate);
        const genderValue = normalizeGender(member.gender);

        const noteParts = [];
        if (member.notes) noteParts.push(String(member.notes).trim());
        if (member.father_or_spouse) noteParts.push(`Father/Spouse: ${String(member.father_or_spouse).trim()}`);
        if (member.age_or_dob && !dobValue) noteParts.push(`Age/DOB: ${String(member.age_or_dob).trim()}`);
        const notesValue = noteParts.join(' | ');

        const fCard = document.createElement('div');
        fCard.className = 'family-member-card bg-gray-50 border border-gray-200 rounded-lg p-3.5 relative';
        fCard.innerHTML = `
            <div class="flex items-center justify-between mb-2.5">
                <span class="text-[11px] font-bold text-purple-700 uppercase tracking-wider">Family Member</span>
                <button type="button" class="remove-family-btn text-red-500 hover:text-red-700 text-xs font-semibold flex items-center">
                    <svg class="w-3.5 h-3.5 mr-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    Remove
                </button>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                <div>
                    <label class="block text-[10px] font-bold text-gray-600 uppercase tracking-wider mb-1">Full Name <span class="text-red-500">*</span></label>
                    <input type="text" name="customers[${cIdx}][family][${nextFIdx}][name]" value="${escapeHtml(member.name)}" required class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-1.5">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-gray-600 uppercase tracking-wider mb-1">Relationship</label>
                    <input type="text" name="customers[${cIdx}][family][${nextFIdx}][relationship]" value="${escapeHtml(member.relationship)}" placeholder="e.g. Wife, Son, Daughter" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-1.5">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-gray-600 uppercase tracking-wider mb-1">Gender</label>
                    <select name="customers[${cIdx}][family][${nextFIdx}][gender]" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-1.5">
                        <option value="" ${genderValue === '' ? 'selected' : ''}>Select</option>
                        <option value="male" ${genderValue === 'male' ? 'selected' : ''}>Male</option>
                        <option value="female" ${genderValue === 'female' ? 'selected' : ''}>Female</option>
                        <option value="other" ${genderValue === 'other' ? 'selected' : ''}>Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-gray-600 uppercase tracking-wider mb-1">Mobile</label>
                    <input type="text" name="customers[${cIdx}][family][${nextFIdx}][mobile]" value="${escapeHtml(member.mobile)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-1.5">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-gray-600 uppercase tracking-wider mb-1">Date of Birth</label>
                    <input type="date" name="customers[${cIdx}][family][${nextFIdx}][date_of_birth]" value="${escapeHtml(dobValue)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-1.5">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-gray-600 uppercase tracking-wider mb-1">Gotra</label>
                    <input type="text" name="customers[${cIdx}][family][${nextFIdx}][gotra]" value="${escapeHtml(member.gotra)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-1.5">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-gray-600 uppercase tracking-wider mb-1">Education</label>
                    <input type="text" name="customers[${cIdx}][family][${nextFIdx}][education]" value="${escapeHtml(member.education)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-1.5">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-gray-600 uppercase tracking-wider mb-1">Occupation</label>
                    <input type="text" name="customers[${cIdx}][family][${nextFIdx}][occupation]" value="${escapeHtml(member.occupation)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-1.5">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-gray-600 uppercase tracking-wider mb-1">Blood Group</label>
                    <input type="text" name="customers[${cIdx}][family][${nextFIdx}][blood_group]" value="${escapeHtml(member.blood_group)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-1.5">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-[10px] font-bold text-gray-600 uppercase tracking-wider mb-1">Notes</label>
                    <input type="text" name="customers[${cIdx}][family][${nextFIdx}][notes]" value="${escapeHtml(notesValue)}" placeholder="Father/Spouse, Age, or extra details" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-1.5">
                </div>
            </div>
        `;

        fCard.querySelector('.remove-family-btn').addEventListener('click', () => {
            fCard.remove();
            updateCounters();
        });

        container.appendChild(fCard);
        updateCounters();
    }

    function createCustomerCard(data = {}, options = {}) {
        const cIdx = nextCustomerIdx++;
        const slipLabel = options.label || `Record #${cIdx + 1}`;
        const slipId = options.slipId || null;
        const startCollapsed = Boolean(options.collapsed);

        const card = document.createElement('div');
        card.className = 'customer-card border border-gray-200 rounded-xl overflow-hidden bg-white transition shadow-sm';
        card.dataset.customerIdx = cIdx;
        card.dataset.nextFamilyIdx = '0';
        if (slipId) card.dataset.slipId = slipId;

        const initialTitle = data.name ? escapeHtml(data.name) : 'New Customer';

        card.innerHTML = `
            <div class="customer-card-header bg-gray-50 px-4 py-3 border-b border-gray-200 flex items-center justify-between gap-2 cursor-pointer select-none">
                <div class="flex items-center space-x-2 min-w-0">
                    <span class="px-2 py-0.5 rounded bg-purple-100 text-purple-700 text-[11px] font-bold shrink-0">${escapeHtml(slipLabel)}</span>
                    <span class="card-title-name text-sm font-bold text-gray-800 truncate">${initialTitle}</span>
                    <span class="card-family-badge px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 text-[11px] font-semibold shrink-0">0 Family</span>
                </div>
                <div class="flex items-center space-x-2 shrink-0">
                    <button type="button" class="toggle-card-btn text-xs font-semibold text-gray-600 hover:text-purple-700 px-2 py-1 rounded hover:bg-gray-200/70 transition">
                        <span class="toggle-label">${startCollapsed ? 'Expand' : 'Collapse'}</span>
                    </button>
                    <button type="button" class="remove-card-btn text-xs font-semibold text-red-600 hover:text-red-800 px-2 py-1 rounded hover:bg-red-50 transition" title="Remove customer record">
                        Remove
                    </button>
                </div>
            </div>

            <div class="customer-card-body p-4 space-y-4 ${startCollapsed ? 'hidden' : ''}">
                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase tracking-wider mb-1">Customer Name <span class="text-red-500">*</span></label>
                    <input type="text" name="customers[${cIdx}][name]" value="${escapeHtml(data.name)}" required class="field-name w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-2">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase tracking-wider mb-1">Father's Name</label>
                        <input type="text" name="customers[${cIdx}][father_name]" value="${escapeHtml(data.father_name)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase tracking-wider mb-1">Gotra</label>
                        <input type="text" name="customers[${cIdx}][gotra]" value="${escapeHtml(data.gotra)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-2">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase tracking-wider mb-1">Label Name</label>
                        <input type="text" name="customers[${cIdx}][label_name]" value="${escapeHtml(data.label_name)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase tracking-wider mb-1">Mobile / Phone Number</label>
                        <input type="text" name="customers[${cIdx}][mobile]" value="${escapeHtml(data.mobile)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-2">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase tracking-wider mb-1">City</label>
                        <input type="text" name="customers[${cIdx}][city]" value="${escapeHtml(data.city)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-2">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-gray-600 uppercase tracking-wider mb-1">Pincode</label>
                        <input type="text" name="customers[${cIdx}][pincode]" value="${escapeHtml(data.pincode)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-2">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase tracking-wider mb-1">Address Line 2</label>
                    <input type="text" name="customers[${cIdx}][address2]" value="${escapeHtml(data.address2)}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm py-2">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase tracking-wider mb-1">Office / Firm Address</label>
                    <textarea name="customers[${cIdx}][office_address]" rows="2" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-purple-500 focus:ring-purple-500 text-sm">${escapeHtml(data.office_address)}</textarea>
                </div>

                <input type="hidden" name="customers[${cIdx}][status]" value="active">

                <!-- Family Members Sub-section -->
                <div class="pt-3 border-t border-gray-200">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h4 class="text-xs font-bold text-gray-700 uppercase tracking-wider">Family Members</h4>
                        <button type="button" class="add-family-btn inline-flex items-center px-2.5 py-1 text-xs font-semibold rounded-lg text-white bg-purple-600 hover:bg-purple-700 transition">
                            + Add Family Member
                        </button>
                    </div>
                    <div class="family-empty-state border border-dashed border-gray-300 rounded-lg p-3 text-center text-xs text-gray-500 bg-gray-50">
                        No family members for this customer yet.
                    </div>
                    <div class="family-members-container space-y-2.5"></div>
                </div>
            </div>
        `;

        // Sync title live
        const nameInput = card.querySelector('.field-name');
        const titleSpan = card.querySelector('.card-title-name');
        nameInput.addEventListener('input', () => {
            titleSpan.textContent = nameInput.value.trim() || 'New Customer';
        });

        // Clicking card syncs left preview if linked to a slip
        card.addEventListener('click', (e) => {
            if (e.target.closest('.remove-card-btn')) return;
            if (slipId) {
                selectSlip(slipId, false);
            } else {
                highlightCard(card, false);
            }
        });

        // Toggle collapse on header or toggle button
        const body = card.querySelector('.customer-card-body');
        const toggleHandler = (e) => {
            e.stopPropagation();
            const isHidden = body.classList.contains('hidden');
            setCardCollapsed(card, !isHidden);
            if (slipId) selectSlip(slipId, false);
        };
        card.querySelector('.toggle-card-btn').addEventListener('click', toggleHandler);
        card.querySelector('.customer-card-header').addEventListener('click', (e) => {
            if (e.target.closest('button')) return;
            toggleHandler(e);
        });

        // Remove customer card (and linked slip thumbnail if present)
        card.querySelector('.remove-card-btn').addEventListener('click', () => {
            if (slipId) {
                removeSlip(slipId);
            } else {
                card.remove();
                updateCounters();
            }
        });

        // Add family member inside this card
        card.querySelector('.add-family-btn').addEventListener('click', () => {
            addFamilyMemberRow(card, {});
        });

        customersContainer.appendChild(card);

        // Populate family members if present
        const familyMembers = Array.isArray(data.family_members)
            ? data.family_members
            : (Array.isArray(data.family) ? data.family : []);
        familyMembers
            .filter(m => m && typeof m === 'object' && Object.values(m).some(v => v !== null && v !== undefined && String(v).trim() !== ''))
            .forEach(member => addFamilyMemberRow(card, member));

        updateCounters();
        return card;
    }

    function updateThumbStatus(slip) {
        if (!slip.thumbEl) return;
        const badge = slip.thumbEl.querySelector('.slip-status-badge');
        const retryBtn = slip.thumbEl.querySelector('.retry-slip-btn');

        const styles = {
            pending: ['bg-gray-700/85 text-white', 'Queued'],
            scanning: ['bg-purple-600 text-white', 'Scanning...'],
            done: ['bg-green-600 text-white', 'Ready'],
            error: ['bg-red-600 text-white', 'Failed'],
        };

        const [cls, text] = styles[slip.status] || styles.pending;
        if (badge) {
            badge.className = `slip-status-badge absolute bottom-1 left-1 right-1 text-[10px] font-bold text-center py-0.5 rounded ${cls}`;
            badge.textContent = text;
        }
        if (retryBtn) {
            retryBtn.classList.toggle('hidden', slip.status !== 'error');
        }
        slip.thumbEl.title = slip.status === 'error' && slip.error ? `Error: ${slip.error}` : slip.label;
    }

    function createThumbnail(slip) {
        const el = document.createElement('div');
        el.className = 'relative aspect-[4/5] rounded-lg overflow-hidden border border-gray-200 bg-gray-100 cursor-pointer group transition';
        el.innerHTML = `
            <img src="${slip.dataUrl}" alt="${escapeHtml(slip.label)}" class="w-full h-full object-cover">
            <span class="absolute top-1 left-1 bg-black/70 text-white text-[10px] font-bold px-1.5 py-0.5 rounded">${escapeHtml(slip.label)}</span>
            <button type="button" class="remove-slip-btn absolute top-1 right-1 bg-red-600 hover:bg-red-700 text-white w-5 h-5 rounded-full flex items-center justify-center opacity-0 group-hover:opacity-100 transition" title="Remove slip">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
            <button type="button" class="retry-slip-btn hidden absolute inset-0 m-auto h-7 w-16 bg-white/95 hover:bg-white text-red-600 text-[10px] font-bold rounded shadow border border-red-200">
                Retry
            </button>
            <span class="slip-status-badge"></span>
        `;

        el.addEventListener('click', (e) => {
            if (e.target.closest('button')) return;
            selectSlip(slip.id, true);
        });

        el.querySelector('.remove-slip-btn').addEventListener('click', (e) => {
            e.stopPropagation();
            removeSlip(slip.id);
        });

        el.querySelector('.retry-slip-btn').addEventListener('click', (e) => {
            e.stopPropagation();
            slip.status = 'pending';
            slip.error = null;
            updateThumbStatus(slip);
            scanQueue.push(slip);
            processScanQueue();
        });

        slip.thumbEl = el;
        updateThumbStatus(slip);
        thumbnailGrid.appendChild(el);
    }

    function removeSlip(slipId) {
        const idx = slips.findIndex(s => s.id === slipId);
        if (idx === -1) return;
        const [slip] = slips.splice(idx, 1);

        if (slip.thumbEl) slip.thumbEl.remove();
        if (slip.customerCardEl) slip.customerCardEl.remove();
        scanQueue = scanQueue.filter(s => s.id !== slipId);

        if (activeSlipId === slipId) {
            if (slips.length > 0) {
                selectSlip(slips[0].id, false);
            } else {
                activeSlipId = null;
                previewContainer.classList.add('hidden');
                imgPreview.src = '';
            }
        }

        updateProgressUI();
        updateCounters();
    }

    function clearAllSlips() {
        slips = [];
        scanQueue = [];
        activeSlipId = null;
        activeCardEl = null;
        nextCustomerIdx = 0;
        thumbnailGrid.innerHTML = '';
        customersContainer.innerHTML = '';
        previewContainer.classList.add('hidden');
        imgPreview.src = '';
        fileInp.value = '';
        updateProgressUI();
        updateCounters();
    }

    function handleFilesSelected(fileList) {
        const files = Array.from(fileList || []).filter(f => f.type.startsWith('image/'));
        if (files.length === 0) return;

        const baseNumber = slips.length;
        const newSlips = [];

        let loaded = 0;
        files.forEach((file, i) => {
            const slip = {
                id: 'slip_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8),
                file,
                dataUrl: '',
                status: 'pending',
                error: null,
                customerCardEl: null,
                thumbEl: null,
                label: `Slip #${baseNumber + i + 1}`,
            };

            slips.push(slip);
            newSlips.push(slip);

            const reader = new FileReader();
            reader.onload = (e) => {
                slip.dataUrl = e.target.result;
                createThumbnail(slip);
                if (!activeSlipId) {
                    selectSlip(slip.id, false);
                }
                loaded++;
                if (loaded === files.length) {
                    scanQueue.push(...newSlips);
                    updateCounters();
                    updateProgressUI();
                    processScanQueue();
                }
            };
            reader.readAsDataURL(file);
        });

        fileInp.value = '';
    }

    async function processScanQueue() {
        if (isScanning) return;
        isScanning = true;
        updateCounters();
        updateProgressUI();

        while (scanQueue.length > 0) {
            const slip = scanQueue.shift();
            if (!slips.includes(slip)) continue;

            slip.status = 'scanning';
            updateThumbStatus(slip);
            updateProgressUI();

            try {
                const formData = new FormData();
                formData.append('scanned_image', slip.file);
                formData.append('_token', csrfToken);

                const response = await fetch(scanUrl, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'ngrok-skip-browser-warning': '1',
                    }
                });

                if (!response.ok) {
                    const textBody = await response.text();
                    throw new Error(`Server Status ${response.status}: ${textBody.substring(0, 200)}`);
                }

                const result = await response.json();
                if (!result.success || !result.data) {
                    throw new Error(result.message || 'Invalid response structure.');
                }

                let aiData = result.data;
                if (typeof aiData === 'string') {
                    aiData = JSON.parse(aiData);
                }

                slip.status = 'done';
                slip.error = null;

                // Keep first scanned customer expanded; collapse subsequent ones to keep screen tidy
                const shouldCollapse = customersContainer.querySelectorAll('.customer-card').length > 0;
                slip.customerCardEl = createCustomerCard(aiData, {
                    label: slip.label,
                    slipId: slip.id,
                    collapsed: shouldCollapse,
                });

                if (!activeCardEl) {
                    selectSlip(slip.id, false);
                }
            } catch (err) {
                console.error(`Error scanning ${slip.label}:`, err);
                slip.status = 'error';
                slip.error = err.message;
            }

            updateThumbStatus(slip);
            updateProgressUI();
            updateCounters();
        }

        isScanning = false;
        updateProgressUI();
        updateCounters();
    }

    // Event bindings
    dropzone.addEventListener('click', () => fileInp.click());
    addMoreSlipsBtn.addEventListener('click', () => fileInp.click());
    clearAllSlipsBtn.addEventListener('click', () => {
        if (slips.length === 0 || confirm('Remove all selected slips and scanned records?')) {
            clearAllSlips();
        }
    });

    fileInp.addEventListener('change', (e) => {
        if (e.target.files.length > 0) {
            handleFilesSelected(e.target.files);
        }
    });

    // Drag & drop support on dropzone
    ['dragenter', 'dragover'].forEach(evt => {
        dropzone.addEventListener(evt, (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropzone.classList.add('border-purple-500', 'bg-purple-50');
        });
    });
    ['dragleave', 'drop'].forEach(evt => {
        dropzone.addEventListener(evt, (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropzone.classList.remove('border-purple-500', 'bg-purple-50');
        });
    });
    dropzone.addEventListener('drop', (e) => {
        if (e.dataTransfer && e.dataTransfer.files.length > 0) {
            handleFilesSelected(e.dataTransfer.files);
        }
    });

    addEmptyCustomerBtn.addEventListener('click', () => {
        const card = createCustomerCard({}, { collapsed: false });
        highlightCard(card, true);
    });

    // Expand any collapsed card before browser blocks submit on invalid hidden inputs
    saveAllBtn.addEventListener('click', () => {
        const cards = customersContainer.querySelectorAll('.customer-card');
        for (const card of cards) {
            const invalid = card.querySelector(':invalid');
            if (invalid) {
                setCardCollapsed(card, false);
                highlightCard(card, true);
                break;
            }
        }
    });

    multiCustomerForm.addEventListener('submit', (e) => {
        if (isScanning) {
            e.preventDefault();
            alert('Please wait until all slips finish scanning before saving.');
            return;
        }
        if (customersContainer.querySelectorAll('.customer-card').length === 0) {
            e.preventDefault();
            alert('Please scan at least one slip or add a customer record before saving.');
        }
    });

    // Restore old customer + family inputs if server-side validation failed
    const oldCustomers = @json(array_values((array) old('customers', [])));
    if (Array.isArray(oldCustomers) && oldCustomers.length > 0) {
        oldCustomers.forEach((cust, i) => {
            createCustomerCard(cust, { label: `Record #${i + 1}`, collapsed: i > 0 });
        });
    } else {
        updateCounters();
    }
});
</script>
@endsection
