window.addEventListener('pageshow', event => {
    if (event.persisted && document.querySelector('form input[name="_token"]')) {
        window.location.reload();
    }
});
