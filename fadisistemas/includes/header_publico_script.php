<script>
document.addEventListener('DOMContentLoaded', function() {
    var menuToggle = document.getElementById('menuToggle');
    var navPublic = document.getElementById('navPublic');
    if (menuToggle && navPublic) {
        menuToggle.addEventListener('click', function() {
            this.classList.toggle('active');
            navPublic.classList.toggle('show');
        });
        navPublic.querySelectorAll('.nav-link').forEach(function(link) {
            link.addEventListener('click', function() {
                menuToggle.classList.remove('active');
                navPublic.classList.remove('show');
            });
        });
    }
});
</script>
