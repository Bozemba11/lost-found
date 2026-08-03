// Bootstrap form validation
document.querySelectorAll('.needs-validation').forEach(form => {
  form.addEventListener('submit', event => {
    if (!form.checkValidity()) {
      event.preventDefault();
      event.stopPropagation();
    }
    form.classList.add('was-validated');
  });
});

// Auto-dismiss alerts after 5s
document.querySelectorAll('.alert-dismissible').forEach(el => {
  setTimeout(() => {
    const bsAlert = bootstrap.Alert.getOrCreateInstance(el);
    bsAlert?.close();
  }, 5000);
});

// Client-side image validation
function validateImageInput(inputEl, previewEl) {
  if (!inputEl) return;
  inputEl.addEventListener('change', function () {
    const file = this.files[0];
    if (!file) return;
    const allowed = ['image/jpeg', 'image/png', 'image/webp'];
    if (!allowed.includes(file.type)) {
      alert('Only JPG, PNG or WEBP images are allowed.');
      this.value = '';
      if (previewEl) previewEl.src = '';
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      alert('Image must be under 5 MB.');
      this.value = '';
      return;
    }
    if (previewEl) {
      const reader = new FileReader();
      reader.onload = e => { previewEl.src = e.target.result; };
      reader.readAsDataURL(file);
    }
  });
}

// Init all image inputs with data-preview attr
document.querySelectorAll('input[type=file][data-preview]').forEach(input => {
  const preview = document.getElementById(input.dataset.preview);
  validateImageInput(input, preview);
});

// Confirm on destructive actions
document.querySelectorAll('[data-confirm]').forEach(el => {
  el.addEventListener('click', e => {
    if (!confirm(el.dataset.confirm)) e.preventDefault();
  });
});

// Homepage report tabs: one panel open, sync button active state
const REPORT_TAB_GROUP = '[data-report-tab-group]';
const reportTabButtons = document.querySelectorAll(
  `${REPORT_TAB_GROUP} [data-bs-toggle="collapse"][data-bs-target]`
);

if (reportTabButtons.length) {
  const reportPanels = [...reportTabButtons]
    .map(btn => document.querySelector(btn.dataset.bsTarget))
    .filter(Boolean);

  reportTabButtons.forEach(btn => {
    const target = document.querySelector(btn.dataset.bsTarget);
    if (!target) return;

    btn.addEventListener('click', () => {
      reportPanels.forEach(panel => {
        if (panel !== target) {
          bootstrap.Collapse.getOrCreateInstance(panel, { toggle: false }).hide();
        }
      });
      reportTabButtons.forEach(b => b.classList.toggle('active', b === btn));
    });

    target.addEventListener('show.bs.collapse', () => {
      reportTabButtons.forEach(b => b.classList.toggle('active', b === btn));
    });
  });
}

// Image preview for report form
const imgInput = document.getElementById('imageInput');
if (imgInput) {
  imgInput.addEventListener('change', function() {
    const file = this.files[0];
    if (!file) return;
    if (!['image/jpeg','image/png','image/webp'].includes(file.type)) {
      alert('Only JPG, PNG or WEBP images are allowed.');
      this.value = '';
      return;
    }
    if (file.size > 5 * 1024 * 1024) {
      alert('Image must be under 5 MB.');
      this.value = '';
      return;
    }
    const reader = new FileReader();
    reader.onload = e => {
      document.getElementById('preview-img').src = e.target.result;
      document.getElementById('preview-wrap').classList.remove('d-none');
    };
    reader.readAsDataURL(file);
  });
}

// Scroll reveal — Intersection Observer
const revealObserver = new IntersectionObserver(
  (entries) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        entry.target.classList.add('revealed');
        revealObserver.unobserve(entry.target);
      }
    });
  },
  { threshold: 0.12, rootMargin: '0px 0px -40px 0px' }
);

document.querySelectorAll('.reveal, .reveal-children').forEach((el) => {
  revealObserver.observe(el);
});
