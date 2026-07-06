        </div>
    </main>

<footer class="puskes-footer">
    <div class="container-fluid py-3 px-md-5 d-flex flex-column flex-md-row justify-content-between align-items-center">
        <div class="footer-left mb-2 mb-md-0 text-center text-md-start">
            <div class="footer-title">Puskesmas - Sistem Informasi</div>
            <div class="footer-sub">Melayani Dengan Sepenuh Hati</div>
        </div>
        <div class="footer-right text-center text-md-end">
            <div class="footer-copy">
                (c) <?= date('Y') ?> Puskesmas. All Rights Reserved.
            </div>
        </div>
    </div>
</footer>

<style>
    :root {
        --green-dark:#0B3B2E;
        --green-soft:#145C49;
        --green-light:#1ABC9C;
        --text-muted:#cfe6df;
    }

    .puskes-footer {
        background: linear-gradient(90deg, var(--green-dark), var(--green-soft));
        color: var(--text-muted);
        box-shadow: 0 -4px 18px rgba(0,0,0,0.2);
        margin-top: auto;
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

    @media (min-width: 992px) {
        .px-md-5 {
            padding-left: 32px !important;
            padding-right: 32px !important;
        }
    }
</style>

<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>

