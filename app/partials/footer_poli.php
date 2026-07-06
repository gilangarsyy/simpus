        </div>
    </main>

<footer class="puskes-footer">
    <div class="footer-inner">
        <div class="footer-brand">
            <div class="footer-logo">
                <img src=BASE_URL . "/public/images/logo.png" alt="Logo Puskesmas">
            </div>
            <div>
                <div class="footer-title">Puskesmas</div>
                <div class="footer-sub">Sistem Informasi Kesehatan</div>
                <div class="footer-tagline">Melayani Dengan Sepenuh Hati</div>
            </div>
        </div>

        <div class="footer-meta">
            <div class="meta-item">
                <i class="bi bi-shield-check"></i>
                <span>Pelayanan terintegrasi</span>
            </div>
            <div class="meta-item">
                <i class="bi bi-clock"></i>
                <span>Proses cepat dan rapi</span>
            </div>
        </div>

        <div class="footer-copy">
            &copy; <?= date('Y') ?> Puskesmas. All Rights Reserved.
        </div>
    </div>
</footer>

<style>
    :root {
        --green-dark: #0B3B2E;
        --green-soft: #145C49;
        --green-light: #1ABC9C;
        --white: #ffffff;
        --text-muted: #cfe6df;
    }

    .puskes-footer {
        background: linear-gradient(90deg, var(--green-dark), var(--green-soft));
        color: var(--text-muted);
        box-shadow: 0 -6px 20px rgba(0, 0, 0, 0.2);
        margin-top: auto;
        position: relative;
        overflow: hidden;
    }

    .puskes-footer::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 3px;
        background: linear-gradient(90deg, var(--green-light), #34d399);
        opacity: 0.9;
    }

    .footer-inner {
        width: 100%;
        margin: 0;
        padding: 18px 32px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        flex-wrap: wrap;
        box-sizing: border-box;
    }

    .footer-brand {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 220px;
    }

    .footer-logo {
        width: 44px;
        height: 44px;
        background: rgba(255, 255, 255, 0.12);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid rgba(255, 255, 255, 0.2);
    }

    .footer-logo img {
        width: 30px;
        height: 30px;
        object-fit: contain;
    }

    .footer-title {
        font-weight: 700;
        font-size: 1rem;
        color: #ffffff;
        letter-spacing: 0.4px;
    }

    .footer-sub {
        font-size: 0.82rem;
        color: rgba(255, 255, 255, 0.85);
    }

    .footer-tagline {
        font-size: 0.75rem;
        color: rgba(255, 255, 255, 0.7);
        margin-top: 2px;
    }

    .footer-meta {
        display: flex;
        gap: 16px;
        flex-wrap: wrap;
        justify-content: center;
        color: rgba(255, 255, 255, 0.85);
        font-size: 0.82rem;
    }

    .meta-item {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: rgba(255, 255, 255, 0.08);
        padding: 6px 10px;
        border-radius: 10px;
        border: 1px solid rgba(255, 255, 255, 0.12);
    }

    .meta-item i {
        font-size: 0.9rem;
        color: #d1fae5;
    }

    .footer-copy {
        font-size: 0.75rem;
        color: rgba(255, 255, 255, 0.7);
        white-space: nowrap;
    }

    @media (max-width: 768px) {
        .footer-inner {
            flex-direction: column;
            align-items: flex-start;
            padding: 18px 20px;
        }

        .footer-copy {
            white-space: normal;
        }
    }
</style>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>

