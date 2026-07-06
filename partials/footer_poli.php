        </div>
    </main>

<footer class="puskes-footer">
    <div class="container-fluid py-3 footer-content d-flex flex-column flex-md-row justify-content-between align-items-center">

        <div class="footer-left mb-2 mb-md-0 text-center text-md-start">
            <div class="footer-title">Puskesmas • Sistem Informasi</div>
            <div class="footer-sub">Melayani Dengan Sepenuh Hati</div>
        </div>

        <div class="footer-right text-center text-md-end">
            <div class="footer-copy">
                © <?= date('Y') ?> Puskesmas. All Rights Reserved.
            </div>
        </div>

    </div>
</footer>

<style>
    :root {
        --green-dark:#0B3B2E;
        --green-soft:#145C49;
        --green-light:#1ABC9C;
        --white:#ffffff;
        --text-muted:#cfe6df;
    }

    .puskes-footer {
        background: linear-gradient(90deg, var(--green-dark), var(--green-soft));
        color: var(--text-muted);
        box-shadow: 0 -4px 18px rgba(0,0,0,0.2);
        margin-top: auto;
        width: 100%;
    }

    .footer-content {
        padding-left: 32px;
        padding-right: 32px;
    }

    .footer-title {
        font-weight: 600;
        font-size: .95rem;
        color: #ffffff;
        letter-spacing: .5px;
    }

    .footer-sub {
        font-size: .78rem;
        color: rgba(255, 255, 255, .75);
    }

    .footer-copy {
        font-size: .78rem;
        color: rgba(255, 255, 255, .8);
    }

    /* Penyelarasan dengan Header */
    @media (min-width: 993px) {
        .footer-left {
            padding-left: 0; /* Align with header logo/padding */
        }
    }

    @media (max-width: 992px) {
        .footer-content {
            padding-left: 16px;
            padding-right: 16px;
        }
        .footer-left {
            padding-left: 0;
        }
    }

    @media (max-width: 768px) {
        .footer-content {
            padding-left: 12px;
            padding-right: 12px;
        }
        .footer-left {
            padding-left: 0; /* Stacked & Centered on mobile */
        }
    }
</style>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>

