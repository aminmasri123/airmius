const form = document.querySelector('form');
const list = document.querySelector('ul');

form.addEventListener('submit', event => {
  event.preventDefault();
  const text = new FormData(form).get('note').trim();
  if (!text) return;
  const item = document.createElement('li');
  item.textContent = text;
  list.append(item);
  form.reset();
});
