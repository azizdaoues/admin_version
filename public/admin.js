// Variables globales pour les contrôles d'affichage
let currentDisplayLimit = 5;
let allTenantRows = [];
let currentPage = 1;
let itemsPerPage = 5;
let pagination = null;

// Classe Pagination
class Pagination {
    constructor(options = {}) {
        this.currentPage = options.currentPage || 1;
        this.totalPages = options.totalPages || 1;
        this.maxVisiblePages = options.maxVisiblePages || 7;
        this.container = document.getElementById(options.containerId || 'paginationContainer');
        this.onPageChange = options.onPageChange || function() {};
        this.render();
    }

    render() {
        // CORRECTION: Supprimer la condition qui cache la pagination
        // La pagination sera toujours affichée maintenant
        // if (this.totalPages <= 1) {
        //     this.container.style.display = 'none';
        //     return;
        // }
        
        this.container.innerHTML = '';
        this.container.style.display = 'flex'; // Toujours visible
        
        const prevBtn = this.createButton('‹', this.currentPage - 1, this.currentPage === 1);
        this.container.appendChild(prevBtn);

        const pageNumbers = this.getVisiblePages();
        pageNumbers.forEach(page => {
            if (page === '...') {
                const dots = document.createElement('span');
                dots.className = 'pagination-dots';
                dots.textContent = '...';
                this.container.appendChild(dots);
            } else {
                const pageBtn = this.createButton(page.toString(), page, false, page === this.currentPage);
                this.container.appendChild(pageBtn);
            }
        });

        const nextBtn = this.createButton('›', this.currentPage + 1, this.currentPage === this.totalPages);
        this.container.appendChild(nextBtn);

        this.createGoToSection();
    }

    createButton(text, page, disabled = false, active = false) {
        const btn = document.createElement('button');
        btn.className = `pagination-btn ${active ? 'active' : ''}`;
        btn.textContent = text;
        btn.disabled = disabled;
        
        if (!disabled) {
            btn.addEventListener('click', () => {
                if (page !== this.currentPage) {
                    this.goToPage(page);
                }
            });
        }
        return btn;
    }

    getVisiblePages() {
        const pages = [];
        const half = Math.floor(this.maxVisiblePages / 2);
        let start = Math.max(1, this.currentPage - half);
        let end = Math.min(this.totalPages, start + this.maxVisiblePages - 1);
        
        if (end - start < this.maxVisiblePages - 1) {
            start = Math.max(1, end - this.maxVisiblePages + 1);
        }

        if (start > 1) {
            pages.push(1);
            if (start > 2) pages.push('...');
        }

        for (let i = start; i <= end; i++) {
            pages.push(i);
        }

        if (end < this.totalPages) {
            if (end < this.totalPages - 1) pages.push('...');
            pages.push(this.totalPages);
        }

        return pages;
    }

    createGoToSection() {
        const goToDiv = document.createElement('div');
        goToDiv.className = 'pagination-go-to';
        
        const label = document.createElement('span');
        label.textContent = 'Go to page';
        
        const input = document.createElement('input');
        input.type = 'number';
        input.min = '1';
        input.max = this.totalPages.toString();
        input.value = this.currentPage.toString();
        
        const confirmBtn = document.createElement('button');
        confirmBtn.textContent = 'confirm';
        
        const handleGoTo = () => {
            const pageNum = parseInt(input.value);
            if (pageNum >= 1 && pageNum <= this.totalPages) {
                this.goToPage(pageNum);
            }
        };
        
        confirmBtn.addEventListener('click', handleGoTo);
        input.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') handleGoTo();
        });
        
        goToDiv.appendChild(label);
        goToDiv.appendChild(input);
        goToDiv.appendChild(confirmBtn);
        this.container.appendChild(goToDiv);
    }

    goToPage(page) {
        if (page >= 1 && page <= this.totalPages && page !== this.currentPage) {
            this.currentPage = page;
            this.render();
            this.onPageChange(page);
        }
    }

    updateTotalPages(newTotal) {
        this.totalPages = newTotal;
        if (this.currentPage > newTotal) {
            this.currentPage = Math.max(1, newTotal);
        }
        this.render();
    }
}

// Fonction pour mettre à jour la limite d'affichage
function updateDisplayLimit() {
    const select = document.getElementById('displayLimit');
    const newLimit = select.value;
    
    if (newLimit === 'all') {
        currentDisplayLimit = 'all';
        // CORRECTION: Toujours afficher la pagination, même en mode "tous"
        document.getElementById('paginationContainer').style.display = 'flex';
        applyDisplayLimit();
    } else {
        currentDisplayLimit = parseInt(newLimit);
        itemsPerPage = currentDisplayLimit;
        currentPage = 1;
        
        initializePagination();
        document.getElementById('paginationContainer').style.display = 'flex';
    }
    applyDisplayLimit(); 
    updateDisplayInfo();
}

// Fonction pour mettre à jour les informations d'affichage
function updateDisplayInfo() {
    const totalCount = document.querySelectorAll('.tenant-row').length;
    const visibleCount = document.querySelectorAll('.tenant-row:not([style*="display: none"])').length;

    document.getElementById('filterResults').textContent = 
        currentDisplayLimit === 'all' || visibleCount === totalCount
            ? `Affichage de tous les ${visibleCount} tenants`
            : `Affichage de ${visibleCount} tenant(s) sur ${totalCount}`;
}

// Fonction pour initialiser la pagination
function initializePagination() {
    const filterValue = document.getElementById('tenantFilter').value.toLowerCase();
    
    let visibleTenants = allTenantRows.filter(row => {
        const tenantName = row.querySelector('strong').textContent.toLowerCase();
        return tenantName.includes(filterValue);
    });
    
    const totalPages = Math.ceil(visibleTenants.length / itemsPerPage);
    
    if (pagination) {
        pagination.updateTotalPages(totalPages);
        pagination.currentPage = currentPage;
        pagination.render();
    } else {
        pagination = new Pagination({
            currentPage: currentPage,
            totalPages: totalPages,
            maxVisiblePages: 7,
            containerId: 'paginationContainer',
            onPageChange: function(page) {
                currentPage = page;
                applyDisplayLimit();
                updateDisplayInfo();
            }
        });
    }
    
    // CORRECTION: S'assurer que la pagination est toujours visible
    document.getElementById('paginationContainer').style.display = 'flex';
}

// Fonction pour appliquer la limite d'affichage
function applyDisplayLimit() {
    const filterValue = document.getElementById('tenantFilter').value.toLowerCase();
    
    // Filtrer les lignes selon le mot-clé
    const visibleRows = allTenantRows.filter(row => {
        const tenantName = row.querySelector('strong').textContent.toLowerCase();
        return tenantName.includes(filterValue);
    });

    // Masquer toutes les lignes d'abord
    allTenantRows.forEach(row => {
        const tenantId = row.getAttribute('data-tenant-id');
        const projectsSection = document.getElementById('projects-' + tenantId);
        row.style.display = 'none';
        if (projectsSection) projectsSection.style.display = 'none';
    });

    // Afficher selon le mode : pagination ou "tous"
    let rowsToDisplay;
    if (currentDisplayLimit === 'all') {
        rowsToDisplay = visibleRows; // Afficher toutes les lignes filtrées
    } else {
        // Appliquer la pagination
        const start = (currentPage - 1) * itemsPerPage;
        const end = start + itemsPerPage;
        rowsToDisplay = visibleRows.slice(start, end);
    }

    // Afficher les lignes sélectionnées
    rowsToDisplay.forEach(row => {
        const tenantId = row.getAttribute('data-tenant-id');
        const projectsSection = document.getElementById('projects-' + tenantId);
        row.style.display = '';
        if (projectsSection) projectsSection.style.display = '';
    });

    updateDisplayInfo(); // Met à jour le compteur d'affichage
}

// Fonction pour développer tout
function expandAll() {
    document.querySelectorAll('.tenant-row:not([style*="display: none"])').forEach(row => {
        const tenantId = row.getAttribute('data-tenant-id');
        const projectsSection = document.getElementById('projects-' + tenantId);
        const icon = document.getElementById('icon-' + tenantId);
        
        if (projectsSection && !projectsSection.classList.contains('show')) {
            projectsSection.classList.add('show');
            icon.classList.add('rotated');
            row.classList.add('expanded');
        }
    });
}

// Fonction pour réduire tout
function collapseAll() {
    document.querySelectorAll('.tenant-row:not([style*="display: none"])').forEach(row => {
        const tenantId = row.getAttribute('data-tenant-id');
        const projectsSection = document.getElementById('projects-' + tenantId);
        const icon = document.getElementById('icon-' + tenantId);
        
        if (projectsSection && projectsSection.classList.contains('show')) {
            projectsSection.classList.remove('show');
            icon.classList.remove('rotated');
            row.classList.remove('expanded');
        }
    });
}

// Fonction pour filtrer les tenants
function filterTenants() {
    applyDisplayLimit();
    updateDisplayInfo();
    
    const visibleCount = document.querySelectorAll('.tenant-row:not([style*="display: none"])').length;
    const totalCount = document.querySelectorAll('.tenant-row').length;
    
    // Mettre à jour la pagination si nécessaire
    if (currentDisplayLimit !== 'all') {
        currentPage = 1;
        initializePagination();
    }
    
    // CORRECTION: Toujours afficher la pagination après filtrage
    document.getElementById('paginationContainer').style.display = 'flex';
    
    document.getElementById('filterResults').textContent = 
        visibleCount === totalCount
        ? `Affichage de tous les ${visibleCount} tenants`
        : `Affichage de ${visibleCount} tenant(s) sur ${totalCount}`;
}

// Fonction pour effacer le filtre
function clearFilter() {
    document.getElementById('tenantFilter').value = '';
    currentPage = 1;
    applyDisplayLimit();
    updateDisplayInfo();
    
    if (currentDisplayLimit !== 'all') {
        initializePagination();
    }
    
    // CORRECTION: Toujours afficher la pagination après nettoyage
    document.getElementById('paginationContainer').style.display = 'flex';
}

// Fonction pour basculer l'affichage des projets
function toggleProjects(tenantId) {
    const projectsSection = document.getElementById('projects-' + tenantId);
    const icon = document.getElementById('icon-' + tenantId);
    const tenantRow = document.querySelector(`[data-tenant-id="${tenantId}"]`);
    
    if (projectsSection.classList.contains('show')) {
        projectsSection.classList.remove('show');
        icon.classList.remove('rotated');
        tenantRow.classList.remove('expanded');
    } else {
        projectsSection.classList.add('show');
        icon.classList.add('rotated');
        tenantRow.classList.add('expanded');
    }
}

// Fonction pour ouvrir le drawer
function openDrawer() {
    const overlay = document.getElementById('drawerOverlay');
    const drawer = document.getElementById('projectDrawer');
    overlay.classList.add('show');
    drawer.classList.add('show');
    document.body.style.overflow = 'hidden';
    setTimeout(() => document.getElementById('drawer_nom_projet').focus(), 300);
}

// Fonction pour fermer le drawer
function closeDrawer() {
    const overlay = document.getElementById('drawerOverlay');
    const drawer = document.getElementById('projectDrawer');
    overlay.classList.remove('show');
    drawer.classList.remove('show');
    document.body.style.overflow = '';
    document.getElementById('drawerProjectForm').reset();
    hidePreview();
}

// Fonction pour mettre à jour l'aperçu
function updatePreview() {
    const nomProjet = document.getElementById('drawer_nom_projet').value.trim();
    const lienGit = document.getElementById('drawer_lien_git').value.trim();
    const description = document.getElementById('drawer_description').value.trim();
    const preview = document.getElementById('projectPreview');

    if (nomProjet || lienGit || description) {
        preview.style.display = 'block';
        setTimeout(() => preview.classList.add('show'), 50);

        document.getElementById('previewNameText').textContent = nomProjet || 'Non défini';
        document.getElementById('previewDateText').textContent = new Date().toLocaleString('fr-FR');

        const gitLink = document.getElementById('previewGitText');
        if (lienGit) {
            gitLink.textContent = lienGit;
            gitLink.href = lienGit;
        } else {
            gitLink.textContent = 'Non défini';
            gitLink.href = '#';
        }

        const descItem = document.getElementById('previewDesc');
        const descText = document.getElementById('previewDescText');
        if (description) {
            descItem.style.display = 'block';
            descText.textContent = description;
        } else {
            descItem.style.display = 'none';
        }
    } else {
        hidePreview();
    }
}

// Fonction pour cacher l'aperçu
function hidePreview() {
    const preview = document.getElementById('projectPreview');
    preview.classList.remove('show');
    setTimeout(() => { preview.style.display = 'none'; }, 300);
}

// Fonction pour mettre à jour les compteurs en temps réel
function updateCountdowns() {
    const countdownElements = document.querySelectorAll('[id^="countdown-"]');
    
    countdownElements.forEach(element => {
        const expirationDate = new Date(element.dataset.expiration);
        const now = new Date();
        const timeLeft = expirationDate.getTime() - now.getTime();
        
        // Extraire l'ID du projet depuis l'ID de l'élément
        const projectId = element.id.replace('countdown-', '');
        
        // Références aux éléments individuels
        const daysElement = document.getElementById(`days-${projectId}`);
        const hoursElement = document.getElementById(`hours-${projectId}`);
        const minutesElement = document.getElementById(`minutes-${projectId}`);
        const secondsElement = document.getElementById(`seconds-${projectId}`);
        
        // Références aux blocs pour le style
        const allBlocks = element.querySelectorAll('.countdown-block');
        
        if (timeLeft > 0) {
            const days = Math.floor(timeLeft / (1000 * 60 * 60 * 24));
            const hours = Math.floor((timeLeft % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            const minutes = Math.floor((timeLeft % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((timeLeft % (1000 * 60)) / 1000);
            
            // Mettre à jour les valeurs
            if (daysElement) daysElement.textContent = String(days).padStart(2, '0');
            if (hoursElement) hoursElement.textContent = String(hours).padStart(2, '0');
            if (minutesElement) minutesElement.textContent = String(minutes).padStart(2, '0');
            if (secondsElement) secondsElement.textContent = String(seconds).padStart(2, '0');
            
            // Appliquer les styles selon le temps restant
            allBlocks.forEach(block => {
                block.classList.remove('warning', 'expired');
                
                if (days === 0 && hours < 24) {
                    // Moins de 24h = warning (orange)
                    block.classList.add('warning');
                } else if (days <= 7) {
                    // 7 jours ou moins = warning léger
                    block.classList.add('warning');
                }
            });
            
            // Changer aussi le badge parent
            const parentBadge = element.closest('td').querySelector('.subscription-badge');
            if (parentBadge) {
                if (days === 0 && hours < 24) {
                    parentBadge.className = 'subscription-badge subscription-warning';
                    parentBadge.querySelector('i').className = 'fas fa-exclamation-triangle me-1';
                } else if (days <= 7) {
                    parentBadge.className = 'subscription-badge subscription-warning';
                    parentBadge.querySelector('i').className = 'fas fa-exclamation-triangle me-1';
                }
            }
        } else {
            // Expiré - afficher 00 partout
            if (daysElement) daysElement.textContent = '00';
            if (hoursElement) hoursElement.textContent = '00';
            if (minutesElement) minutesElement.textContent = '00';
            if (secondsElement) secondsElement.textContent = '00';
            
            // Style expiré (rouge)
            allBlocks.forEach(block => {
                block.classList.remove('warning');
                block.classList.add('expired');
            });
            
            // Changer le badge parent
            const parentBadge = element.closest('td').querySelector('.subscription-badge');
            if (parentBadge) {
                parentBadge.className = 'subscription-badge subscription-expired';
                parentBadge.querySelector('i').className = 'fas fa-times-circle me-1';
            }
        }
    });
}

// Initialisation au chargement de la page
document.addEventListener('DOMContentLoaded', function() {
    // Sauvegarder toutes les lignes au chargement
    allTenantRows = Array.from(document.querySelectorAll('.tenant-row'));
    
    // Lire la valeur par défaut depuis le HTML
    const selectElement = document.getElementById('displayLimit');
    if (selectElement) {
        currentDisplayLimit = selectElement.value;
        
        // CORRECTION: Toujours initialiser la pagination, même pour "all"
        if (currentDisplayLimit !== 'all') {
            itemsPerPage = parseInt(currentDisplayLimit);
        } else {
            // En mode "all", définir itemsPerPage = nombre total pour la pagination
            itemsPerPage = allTenantRows.length || 1;
        }
        
        initializePagination();
        // CORRECTION: Toujours afficher la pagination
        document.getElementById('paginationContainer').style.display = 'flex';
    }
    
    applyDisplayLimit();
    updateDisplayInfo();

    // Gestion du modal de renouvellement d'abonnement par projet
    document.querySelectorAll('.subscription-btn-project').forEach(btn => {
        btn.addEventListener('click', function() {
            const projectId = this.getAttribute('data-project-id');
            const tenantName = this.getAttribute('data-tenant-name');
            const projectName = this.getAttribute('data-project-name');
            const currentExpiration = this.getAttribute('data-current-expiration');
            const routeUrl = this.getAttribute('data-renew-route');
            
            // Mettre à jour le formulaire du modal
            document.getElementById('tenant_name').value = tenantName;
            document.getElementById('project_name').value = projectName;
            document.getElementById('current_expiration').value = currentExpiration || 'Non définie';

            // Définir la date minimale à demain
            const tomorrow = new Date();
            tomorrow.setDate(tomorrow.getDate() + 1);
            document.getElementById('subscription_expire_at').min = tomorrow.toISOString().split('T')[0];

            // Pré-remplir avec +1 mois si possible
            if (currentExpiration) {
                const currentDate = new Date(currentExpiration);
                const nextMonth = new Date(currentDate);
                nextMonth.setMonth(nextMonth.getMonth() + 1);
                document.getElementById('subscription_expire_at').value = nextMonth.toISOString().split('T')[0];
            } else {
                const nextMonth = new Date();
                nextMonth.setMonth(nextMonth.getMonth() + 1);
                document.getElementById('subscription_expire_at').value = nextMonth.toISOString().split('T')[0];
            }

            // Mettre à jour l'action du formulaire
            document.getElementById('subscriptionForm').action = routeUrl;
        });
    });

    // Validation et aperçu en temps réel pour le drawer
    const nomProjetInput = document.getElementById('drawer_nom_projet');
    const lienGitInput = document.getElementById('drawer_lien_git');
    const descriptionInput = document.getElementById('drawer_description');

    if (nomProjetInput) {
        nomProjetInput.addEventListener('input', function () {
            this.classList.toggle('is-invalid', !/^[a-zA-Z0-9\-_]*$/.test(this.value));
            updatePreview();
        });
    }

    if (lienGitInput) {
        lienGitInput.addEventListener('input', updatePreview);
    }

    if (descriptionInput) {
        descriptionInput.addEventListener('input', updatePreview);
    }

    // Fermer drawer avec Échap
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') closeDrawer();
    });

    // Gestion du formulaire drawer
    const drawerForm = document.getElementById('drawerProjectForm');
    if (drawerForm) {
        drawerForm.addEventListener('submit', function (e) {
            const nom = document.getElementById('drawer_nom_projet').value.trim();
            const git = document.getElementById('drawer_lien_git').value.trim();

            if (!nom || !git) {
                e.preventDefault();
                alert('Veuillez remplir les champs obligatoires.');
                return;
            }

            if (!/^[a-zA-Z0-9\-_]+$/.test(nom)) {
                e.preventDefault();
                alert('Le nom du projet ne doit contenir que des lettres, chiffres, tirets (-) et underscores (_).');
                return;
            }

            if (!confirm(`Créer le projet "${nom}" ?`)) {
                e.preventDefault();
                return;
            }
        });
    }

    // Gestion des formulaires de mise à jour
    const updateForms = document.querySelectorAll('.update-form');
    const loadingOverlay = document.getElementById('loadingOverlay');

    updateForms.forEach(form => {
        form.addEventListener('submit', function(e) {
            const btn = this.querySelector('.update-btn');
            const projectName = btn.getAttribute('data-project-name');
            if (!confirm(`Mettre à jour le projet "${projectName}" ?`)) {
                e.preventDefault();
                return;
            }
            if (loadingOverlay) {
                loadingOverlay.style.display = 'block';
            }
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>En cours...';
        });
    });

    // Initialiser le compteur de résultats
    const totalTenants = document.querySelectorAll('.tenant-row').length;
    const filterResults = document.getElementById('filterResults');
    if (filterResults) {
        filterResults.textContent = `Affichage de tous les ${totalTenants} tenants`;
    }

    // Mettre à jour les compteurs toutes les secondes
    updateCountdowns();
    setInterval(updateCountdowns, 1000);
});
