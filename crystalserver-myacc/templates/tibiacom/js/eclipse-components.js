document.addEventListener('click',event=>{const button=event.target.closest('[data-ec-confirm]');if(button&&!window.confirm(button.dataset.ecConfirm)){event.preventDefault();}});
