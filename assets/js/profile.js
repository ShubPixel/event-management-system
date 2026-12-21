// Keep unsaved fields in the other forms intact during photo and profile updates.
(() => {
  const layout = document.querySelector('.profile-layout');
  if (!layout || !window.fetch) return;
  setupEmailCode(layout.querySelector('#profile-details'));

  layout.addEventListener('change', event => {
    if (event.target.name !== 'profile_photo' || !event.target.files.length) return;
    const form = event.target.form;
    if (event.target.files[0].size > 2 * 1024 * 1024) {
      form.querySelector('.save-result').textContent = 'Choose a JPG, PNG or WebP up to 2 MB.';
      event.target.value = '';
      return;
    }
    if (form.requestSubmit) form.requestSubmit();
    else form.submit();
  });

  layout.addEventListener('submit', async event => {
    const form = event.target;
    if (!['profile-photo', 'profile-details'].includes(form.id)) return;
    event.preventDefault();
    if (layout.hasAttribute('aria-busy')) return;
    const photo = form.id === 'profile-photo';
    const data = new FormData(form);
    if (event.submitter?.name) data.set(event.submitter.name, event.submitter.value);
    const status = form.querySelector('.save-result');
    status.textContent = 'Saving…';
    layout.setAttribute('aria-busy', 'true');
    const controls = layout.querySelectorAll('#profile-details button, #profile-details input, #profile-photo input, #profile-photo button');
    controls.forEach(control => control.disabled = true);
    try {
      // The hidden "action" field shadows HTMLFormElement.action.
      const response = await fetch(window.location.href, {
        method: 'POST', body: data, headers: {'X-Requested-With': 'XMLHttpRequest'}
      });
      if (response.redirected || response.status === 419) {
        status.textContent = 'Session expired. Sign in again in another tab before retrying.';
        return;
      }
      if (!response.ok) throw new Error();
      const page = new DOMParser().parseFromString(await response.text(), 'text/html');
      const updated = page.getElementById(form.id);
      if (!updated) throw new Error();
      const header = page.querySelector('.header-account');
      if (header) document.querySelector('.header-account')?.replaceWith(header);
      if (photo) {
        form.replaceWith(updated);
      } else {
        const otpError = updated.querySelector('#otp-error')?.textContent;
        if (otpError && form.querySelector('.otp-inputs')) {
          status.textContent = '';
          controls.forEach(control => control.disabled = false);
          rejectEmailCode(form, otpError);
          return;
        }
        if (updated.hasAttribute('data-email-verified') && form.querySelector('[data-otp-submit]')) {
          status.textContent = 'Email verified.';
          await stampEmailCode(form);
        }
        document.querySelector('.profile-card').replaceWith(page.querySelector('.profile-card'));
        form.replaceWith(updated);
        setupEmailCode(updated);
        const error = [...updated.querySelectorAll('small.field-error')].find(el => el.textContent.trim());
        const focusTarget = error?.parentElement.querySelector('input') ||
          updated.querySelector('[name=email_code]') || updated.querySelector('.save-result');
        focusTarget.focus({preventScroll: true});
        focusTarget.scrollIntoView({block: 'nearest'});
      }
    } catch {
      status.textContent = 'Could not confirm the save. Check your connection and try again.';
    } finally {
      controls.forEach(control => control.disabled = false);
      layout.removeAttribute('aria-busy');
    }
  });
})();
