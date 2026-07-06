<?php
/**
 * Admin Footer Partial (Cleared)
 */
?>
        </main> <!-- End scroll-content-area -->
    </div> <!-- End main-wrapper-modular -->

    <!-- MODAL INJECTION AREA: Modals harus di sini agar tidak nested dalam main content -->
    <?php 
    // Jika ada $modal_content yang di-set dari halaman, render di sini
    if (isset($modal_content)) {
        echo $modal_content;
    }
    ?>

    <!-- Global Scripts -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Sidebar & UI Logic Premium -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggle = document.getElementById('sidebarToggle');
            const sidebar = document.getElementById('sidebar');
            const body = document.body;

            if (sidebarToggle && sidebar) {
                sidebarToggle.addEventListener('click', function() {
                    body.classList.toggle('sidebar-toggled');
                    sidebar.classList.toggle('active');
                    
                    // Save state in cookie (30 days)
                    const isCollapsed = body.classList.contains('sidebar-toggled');
                    document.cookie = "sidebar_state=" + (isCollapsed ? "collapsed" : "expanded") + "; path=/; max-age=" + (30 * 24 * 60 * 60);
                });
            }

            // Mobile: Close menu on content click if open
            const contentArea = document.querySelector('.scroll-content-area');
            if (contentArea) {
                contentArea.addEventListener('click', function() {
                    if (window.innerWidth <= 1200 && sidebar.classList.contains('active')) {
                        sidebar.classList.remove('active');
                    }
                });
            }

            // --- EXECUTIVE REAL-TIME CLOCK LOGIC ---
            function updateExecutiveTime() {
                const clockEl = document.getElementById('digitalClock');
                const dateEl = document.getElementById('digitalDate');
                if (!clockEl || !dateEl) return;

                const now = new Date();
                
                // Format Time: HH:mm:ss
                const timeStr = now.toLocaleTimeString('id-ID', { 
                    hour: '2-digit', 
                    minute: '2-digit', 
                    second: '2-digit',
                    hour12: false 
                });
                clockEl.textContent = timeStr.replace(/\./g, ':');

                // Format Date: Hari, DD Bulan YYYY
                const dateStr = now.toLocaleDateString('id-ID', {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric'
                });
                dateEl.textContent = dateStr;
            }

            setInterval(updateExecutiveTime, 1000);
            updateExecutiveTime(); // Initial call
        });
    </script>
</body>
</html>

