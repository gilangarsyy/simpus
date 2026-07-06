<?php
if (!isset($pasien)) {
    return;
}
$tgl_lahir = $tgl_lahir ?? null;
$umur = $umur ?? null;
?>
<!-- MODAL EDIT PASIEN -->
<div class="modal fade" id="modalEditPasien" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header modal-edit-header">
                <div class="d-flex align-items-center w-100">
                    <div class="modal-edit-icon me-3">
                        <i class="bi bi-pencil-square fs-5"></i>
                    </div>
                    <div class="flex-grow-1">
                        <h5 class="modal-title mb-0 fw-bold">Edit Data Pasien</h5>
                        <p class="modal-edit-subtitle mb-0 small mt-1">Perbarui informasi pasien</p>
                    </div>
                    <button type="button"
                            class="btn-close btn-close-white"
                            data-bs-dismiss="modal"
                            aria-label="Close"></button>
                </div>
            </div>

            <div class="modal-body modal-edit-body">
                <form method="post" autocomplete="off" id="formEditPasien">
                    <input type="hidden" name="action" value="update_pasien">

                    <div class="info-readonly-section mb-4">
                        <div class="section-header mb-3">
                            <h6 class="fw-bold mb-0">
                                <i class="bi bi-info-circle me-2"></i>Informasi Identitas (Tidak Dapat Diubah)
                            </h6>
                            <p class="text-muted small mb-0 mt-1">Data identitas resmi pasien</p>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="info-box card h-100">
                                    <div class="card-body p-3">
                                        <label class="info-label">
                                            <i class="bi bi-card-text me-2"></i>No. Rekam Medis
                                        </label>
                                        <div class="info-value info-value--strong">
                                            <?= e($pasien['no_rm']) ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="info-box card h-100">
                                    <div class="card-body p-3">
                                        <label class="info-label">
                                            <i class="bi bi-credit-card me-2"></i>NIK
                                        </label>
                                        <div class="info-value info-value--mono">
                                            <?= e($pasien['nik']) ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-4">
                                <div class="info-box card h-100">
                                    <div class="card-body p-3">
                                        <label class="info-label">
                                            <i class="bi bi-gender-ambiguous me-2"></i>Jenis Kelamin
                                        </label>
                                        <div class="info-value">
                                            <?= $pasien['jk'] == 'L' ? 'Laki-laki' : 'Perempuan' ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="info-box card h-100">
                                    <div class="card-body p-3">
                                        <label class="info-label">
                                            <i class="bi bi-calendar-date me-2"></i>Tanggal Lahir
                                        </label>
                                        <div class="info-value">
                                            <?= $pasien['tgl_lahir'] ? date('d-m-Y', strtotime($pasien['tgl_lahir'])) : '-' ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="info-box card h-100">
                                    <div class="card-body p-3">
                                        <label class="info-label">
                                            <i class="bi bi-calendar3 me-2"></i>Umur
                                        </label>
                                        <div class="info-value">
                                            <?php if ($tgl_lahir && $umur instanceof DateInterval): ?>
                                                <span class="text-primary"><?= (int)$umur->y ?></span> tahun
                                                <span class="text-secondary"><?= (int)$umur->m ?></span> bulan
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="edit-form-section">
                        <div class="section-header mb-3">
                            <h6 class="fw-bold mb-0">
                                <i class="bi bi-pencil me-2"></i>Data yang Dapat Diedit
                            </h6>
                            <p class="text-muted small mb-0 mt-1">Perbarui informasi yang dapat diubah</p>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="form-field-card card h-100">
                                    <div class="card-body p-3">
                                        <label class="form-label fw-semibold d-flex align-items-center justify-content-between">
                                            <span>
                                                <i class="bi bi-person me-2"></i>Nama Lengkap
                                            </span>
                                            <span class="text-danger small">* Wajib</span>
                                        </label>
                                        <input type="text"
                                               name="nama"
                                               class="form-control"
                                               value="<?= e($pasien['nama']) ?>"
                                               required>
                                        <small class="text-muted d-block mt-1">
                                            <i class="bi bi-info-circle me-1"></i>Nama lengkap sesuai identitas
                                        </small>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-field-card card h-100">
                                    <div class="card-body p-3">
                                        <label class="form-label fw-semibold d-flex align-items-center justify-content-between">
                                            <span>
                                                <i class="bi bi-telephone me-2"></i>No. Telepon
                                            </span>
                                            <span class="text-danger small">* Wajib</span>
                                        </label>
                                        <input type="text"
                                               name="no_telp"
                                               class="form-control"
                                               value="<?= e($pasien['no_telp']) ?>"
                                               required
                                               oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                                        <small class="text-muted d-block mt-1">
                                            <i class="bi bi-info-circle me-1"></i>Minimal 10 digit angka
                                        </small>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-field-card card h-100">
                                    <div class="card-body p-3">
                                        <label class="form-label fw-semibold d-flex align-items-center">
                                            <i class="bi bi-envelope me-2"></i>Email
                                        </label>
                                        <input type="email"
                                               name="email"
                                               class="form-control"
                                               value="<?= e($pasien['email']) ?>">
                                        <small class="text-muted d-block mt-1">
                                            <i class="bi bi-info-circle me-1"></i>Format: nama@domain.com
                                        </small>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-field-card card h-100">
                                    <div class="card-body p-3">
                                        <label class="form-label fw-semibold d-flex align-items-center">
                                            <i class="bi bi-droplet me-2"></i>Golongan Darah
                                        </label>
                                        <select name="gol_darah" class="form-select">
                                            <option value="">-- Tidak Tahu --</option>
                                            <option value="A" <?= ($pasien['gol_darah'] ?? '') === 'A' ? 'selected' : '' ?>>A</option>
                                            <option value="B" <?= ($pasien['gol_darah'] ?? '') === 'B' ? 'selected' : '' ?>>B</option>
                                            <option value="AB" <?= ($pasien['gol_darah'] ?? '') === 'AB' ? 'selected' : '' ?>>AB</option>
                                            <option value="O" <?= ($pasien['gol_darah'] ?? '') === 'O' ? 'selected' : '' ?>>O</option>
                                        </select>
                                        <small class="text-muted d-block mt-1">
                                            <i class="bi bi-info-circle me-1"></i>Pilih jika diketahui
                                        </small>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-field-card card h-100">
                                    <div class="card-body p-3">
                                        <label class="form-label fw-semibold d-flex align-items-center">
                                            <i class="bi bi-heart me-2"></i>No. BPJS
                                        </label>
                                        <input type="text"
                                               name="no_bpjs"
                                               class="form-control"
                                               value="<?= e($pasien['no_bpjs']) ?>"
                                               oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                                        <small class="text-muted d-block mt-1">
                                            <i class="bi bi-info-circle me-1"></i>Nomor kartu BPJS
                                        </small>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-field-card card h-100">
                                    <div class="card-body p-3">
                                        <label class="form-label fw-semibold d-flex align-items-center">
                                            <i class="bi bi-people me-2"></i>Nama Wali
                                        </label>
                                        <input type="text"
                                               name="nama_wali"
                                               class="form-control"
                                               value="<?= e($pasien['nama_wali']) ?>">
                                        <small class="text-muted d-block mt-1">
                                            <i class="bi bi-info-circle me-1"></i>Untuk pasien anak/dibawa orang lain
                                        </small>
                                    </div>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="form-field-card card">
                                    <div class="card-body p-3">
                                        <label class="form-label fw-semibold d-flex align-items-center">
                                            <i class="bi bi-geo-alt me-2"></i>Alamat Lengkap
                                        </label>
                                        <textarea name="alamat"
                                                  class="form-control"
                                                  rows="3"
                                                  placeholder="Masukkan alamat lengkap pasien..."><?= e($pasien['alamat']) ?></textarea>
                                        <small class="text-muted d-block mt-1">
                                            <i class="bi bi-info-circle me-1"></i>Alamat tempat tinggal saat ini
                                        </small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="modal-edit-notes alert alert-info mt-4">
                        <div class="d-flex align-items-start">
                            <div class="alert-icon me-3">
                                <i class="bi bi-exclamation-circle-fill"></i>
                            </div>
                            <div class="flex-grow-1">
                                <div class="fw-semibold mb-2">Penting untuk diperiksa:</div>
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <div class="note-item">
                                            <i class="bi bi-check-circle me-2"></i>Data sesuai identitas resmi
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="note-item">
                                            <i class="bi bi-check-circle me-2"></i>Nomor telepon valid
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="note-item">
                                            <i class="bi bi-check-circle me-2"></i>Email format benar
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="note-item">
                                            <i class="bi bi-check-circle me-2"></i>Perubahan tersimpan permanen
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <div class="modal-footer modal-edit-footer">
                <div class="d-flex w-100 justify-content-between align-items-center flex-wrap gap-2">
                    <div class="text-muted small">
                        <i class="bi bi-clock-history me-1"></i>
                        ID Pasien: <?= e($pasien['no_rm']) ?>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button"
                                class="btn btn-outline-secondary px-4 py-2 rounded-pill fw-semibold d-flex align-items-center"
                                data-bs-dismiss="modal">
                            <i class="bi bi-x-lg me-2"></i>Batal
                        </button>
                        <button type="submit"
                                form="formEditPasien"
                                class="btn btn-primary px-4 py-2 rounded-pill fw-semibold d-flex align-items-center">
                            <i class="bi bi-check-lg me-2"></i>Simpan Perubahan
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
#modalEditPasien .modal-dialog {
    max-width: 800px;
}

#modalEditPasien .modal-content {
    border-radius: 16px;
    overflow: hidden;
    animation: modalSlideIn 0.3s ease-out;
}

#modalEditPasien .modal-edit-header {
    background: linear-gradient(135deg, var(--loket-green, #059669) 0%, var(--loket-dark, #065f46) 100%);
    color: #fff;
    border-bottom: none;
    padding: 1.5rem 1.75rem;
}

#modalEditPasien .modal-edit-subtitle {
    color: rgba(255, 255, 255, 0.85);
}

#modalEditPasien .modal-edit-icon {
    background: rgba(255, 255, 255, 0.15);
    width: 44px;
    height: 44px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
}

#modalEditPasien .modal-edit-body {
    padding: 1.5rem;
    background: #f8fafc;
}

#modalEditPasien .section-header {
    padding-bottom: 0.75rem;
    border-bottom: 2px solid #f3f4f6;
    margin-bottom: 1rem;
}

#modalEditPasien .info-box,
#modalEditPasien .form-field-card {
    border-radius: 10px;
    border: 2px solid #e5e7eb;
    background: #fff;
    transition: all 0.2s ease;
}

#modalEditPasien .info-box:hover {
    border-color: var(--loket-green, #059669);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(5, 150, 105, 0.1);
}

#modalEditPasien .form-field-card:hover {
    border-color: #3b82f6;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(59, 130, 246, 0.1);
}

#modalEditPasien .info-label {
    font-size: 0.8rem;
    color: #6b7280;
    margin-bottom: 0.5rem;
    display: flex;
    align-items: center;
    font-weight: 600;
}

#modalEditPasien .info-label i {
    color: var(--loket-green, #059669);
}

#modalEditPasien .info-value {
    font-size: 0.95rem;
    color: #374151;
    padding: 0.5rem;
    background: #f9fafb;
    border-radius: 6px;
    min-height: 44px;
    display: flex;
    align-items: center;
}

#modalEditPasien .info-value--strong {
    font-weight: 600;
    color: #111827;
}

#modalEditPasien .info-value--mono {
    font-family: "Courier New", monospace;
    font-size: 0.95rem;
}

#modalEditPasien .form-control,
#modalEditPasien .form-select {
    border-radius: 8px;
    border: 1px solid #d1d5db;
    padding: 0.625rem 0.75rem;
    font-size: 0.9rem;
    transition: all 0.2s ease;
    background: #fff;
}

#modalEditPasien .form-control:focus,
#modalEditPasien .form-select:focus {
    border-color: var(--loket-green, #059669);
    box-shadow: 0 0 0 3px rgba(5, 150, 105, 0.1);
    outline: none;
}

#modalEditPasien small.text-muted {
    font-size: 0.75rem;
    margin-top: 0.25rem;
    display: block;
}

#modalEditPasien .modal-edit-notes {
    background: linear-gradient(135deg, #f0f9ff 0%, #e0f2fe 100%);
    border: 2px solid #bae6fd;
    color: #0369a1;
    font-size: 0.85rem;
    border-radius: 10px;
    padding: 1rem;
}

#modalEditPasien .modal-edit-notes .alert-icon {
    background: rgba(14, 165, 233, 0.1);
    width: 36px;
    height: 36px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #0284c7;
}

#modalEditPasien .note-item {
    display: flex;
    align-items: center;
    font-size: 0.8rem;
    margin-bottom: 0.25rem;
}

#modalEditPasien .note-item i {
    color: #10b981;
    font-size: 0.8rem;
}

#modalEditPasien .modal-edit-footer {
    background: #fff;
    border-top: 1px solid #e5e7eb;
    padding: 0.75rem 1.5rem;
}

@keyframes modalSlideIn {
    from {
        opacity: 0;
        transform: translateY(-20px) scale(0.98);
    }
    to {
        opacity: 1;
        transform: translateY(0) scale(1);
    }
}

@media (max-width: 768px) {
    #modalEditPasien .modal-dialog {
        margin: 0.5rem;
        max-width: calc(100vw - 1rem);
    }

    #modalEditPasien .modal-edit-body {
        padding: 1rem;
    }

    #modalEditPasien .form-field-card,
    #modalEditPasien .info-box {
        margin-bottom: 0.75rem;
    }

    #modalEditPasien .modal-edit-footer .d-flex {
        flex-direction: column;
        align-items: flex-start;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('formEditPasien');

    if (form) {
        const phoneInput = form.querySelector('input[name="no_telp"]');
        if (phoneInput) {
            phoneInput.addEventListener('blur', function() {
                const value = this.value.trim();
                const parentCard = this.closest('.form-field-card');

                if (value && value.length < 10) {
                    this.classList.add('is-invalid');
                    parentCard?.classList.add('border-danger');
                    const helpText = this.nextElementSibling;
                    if (helpText) {
                        helpText.innerHTML = '<span class="text-danger"><i class="bi bi-exclamation-circle me-1"></i>Minimal 10 digit angka</span>';
                    }
                } else {
                    this.classList.remove('is-invalid');
                    parentCard?.classList.remove('border-danger');
                    const helpText = this.nextElementSibling;
                    if (helpText) {
                        helpText.innerHTML = '<span class="text-muted"><i class="bi bi-info-circle me-1"></i>Minimal 10 digit angka</span>';
                    }
                }
            });
        }

        const emailInput = form.querySelector('input[name="email"]');
        if (emailInput) {
            emailInput.addEventListener('blur', function() {
                const value = this.value.trim();
                const parentCard = this.closest('.form-field-card');

                if (value && !isValidEmail(value)) {
                    this.classList.add('is-invalid');
                    parentCard?.classList.add('border-danger');
                    const helpText = this.nextElementSibling;
                    if (helpText) {
                        helpText.innerHTML = '<span class="text-danger"><i class="bi bi-exclamation-circle me-1"></i>Format email tidak valid</span>';
                    }
                } else {
                    this.classList.remove('is-invalid');
                    parentCard?.classList.remove('border-danger');
                    const helpText = this.nextElementSibling;
                    if (helpText) {
                        helpText.innerHTML = '<span class="text-muted"><i class="bi bi-info-circle me-1"></i>Format: nama@domain.com</span>';
                    }
                }
            });
        }

        form.addEventListener('submit', function(e) {
            let isValid = true;
            const errors = [];
            const errorFields = [];

            const nama = form.querySelector('input[name="nama"]').value.trim();
            const noTelp = form.querySelector('input[name="no_telp"]').value.trim();

            if (!nama) {
                errors.push('Nama lengkap harus diisi');
                errorFields.push('nama');
                isValid = false;
            }

            if (!noTelp) {
                errors.push('No. Telepon harus diisi');
                errorFields.push('no_telp');
                isValid = false;
            } else if (noTelp.length < 10) {
                errors.push('No. Telepon minimal 10 digit');
                errorFields.push('no_telp');
                isValid = false;
            }

            const email = form.querySelector('input[name="email"]').value.trim();
            if (email && !isValidEmail(email)) {
                errors.push('Format email tidak valid');
                errorFields.push('email');
                isValid = false;
            }

            if (!isValid) {
                e.preventDefault();

                errorFields.forEach(fieldName => {
                    const field = form.querySelector(`[name="${fieldName}"]`);
                    const parentCard = field?.closest('.form-field-card');
                    if (parentCard) {
                        parentCard.classList.add('border-danger', 'border-2');
                    }
                });

                showFormErrors(errors);
                return false;
            }

            if (!confirm('Simpan perubahan data pasien ini?')) {
                e.preventDefault();
                return false;
            }

            return true;
        });

        form.addEventListener('input', function(e) {
            const input = e.target;
            const parentCard = input.closest('.form-field-card');
            if (parentCard && parentCard.classList.contains('border-danger')) {
                parentCard.classList.remove('border-danger', 'border-2');
                input.classList.remove('is-invalid');

                const helpText = input.nextElementSibling;
                if (helpText) {
                    const fieldName = input.getAttribute('name');
                    const helpMessages = {
                        nama: 'Nama lengkap sesuai identitas',
                        no_telp: 'Minimal 10 digit angka',
                        email: 'Format: nama@domain.com',
                        no_bpjs: 'Nomor kartu BPJS',
                        nama_wali: 'Untuk pasien anak/dibawa orang lain',
                        alamat: 'Alamat tempat tinggal saat ini'
                    };
                    if (helpMessages[fieldName]) {
                        helpText.innerHTML = `<span class="text-muted"><i class="bi bi-info-circle me-1"></i>${helpMessages[fieldName]}</span>`;
                    }
                }
            }
        });
    }

    function isValidEmail(email) {
        const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return re.test(email);
    }

    function showFormErrors(errors) {
        let errorHtml = '<div class="alert alert-danger mb-3 border-2 border-danger" style="border-radius: 10px;">';
        errorHtml += '<div class="d-flex align-items-start">';
        errorHtml += '<div class="alert-icon me-3" style="background: rgba(220, 38, 38, 0.1); width: 36px; height: 36px; border-radius: 8px; display: flex; align-items: center; justify-content: center;">';
        errorHtml += '<i class="bi bi-exclamation-triangle-fill" style="color: #dc2626;"></i>';
        errorHtml += '</div>';
        errorHtml += '<div class="flex-grow-1">';
        errorHtml += '<div class="fw-semibold mb-2" style="color: #dc2626;">Perbaiki kesalahan berikut:</div>';
        errorHtml += '<ul class="mb-0 ps-3" style="font-size: 0.85rem;">';
        errors.forEach(error => {
            errorHtml += `<li>${error}</li>`;
        });
        errorHtml += '</ul>';
        errorHtml += '</div>';
        errorHtml += '</div>';
        errorHtml += '</div>';

        const modalBody = document.querySelector('#modalEditPasien .modal-body');
        if (modalBody) {
            const existingAlert = modalBody.querySelector('.alert-danger');
            if (existingAlert) {
                existingAlert.remove();
            }

            const readonlySection = modalBody.querySelector('.info-readonly-section');
            if (readonlySection) {
                readonlySection.insertAdjacentHTML('afterend', errorHtml);
            } else {
                modalBody.insertAdjacentHTML('afterbegin', errorHtml);
            }

            modalBody.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }

    const editModal = document.getElementById('modalEditPasien');
    if (editModal) {
        editModal.addEventListener('show.bs.modal', function() {
            const errorAlerts = this.querySelectorAll('.alert-danger');
            errorAlerts.forEach(alert => alert.remove());

            const errorCards = this.querySelectorAll('.border-danger');
            errorCards.forEach(card => {
                card.classList.remove('border-danger', 'border-2');
            });

            const invalidInputs = this.querySelectorAll('.is-invalid');
            invalidInputs.forEach(input => {
                input.classList.remove('is-invalid');
            });
        });
    }
});
</script>



