/*
 * providencePluginUserMenu : la déconnexion n'est acceptée qu'en POST, avec le jeton CSRF (providence_hosting,
 * lot CA-19). Une entrée du menu du haut ne peut être qu'un lien, donc un GET, refusé (403). On intercepte le clic
 * sur ce lien et on soumet à la place le formulaire de déconnexion du pied de page d'origine : la CSS du greffon le
 * masque, mais il reste dans la page avec son jeton.
 */
(function () {
	function formulaireDeconnexion() {
		var formulaires = document.querySelectorAll('form[method="post"]');
		for (var i = 0; i < formulaires.length; i++) {
			if (/\/system\/auth\/logout\/?$/i.test(formulaires[i].getAttribute('action') || '')) { return formulaires[i]; }
		}
		return null;
	}
	document.addEventListener('click', function (e) {
		var lien = e.target.closest ? e.target.closest('a[href]') : null;
		if (!lien || !/\/system\/auth\/logout\/?$/i.test(lien.getAttribute('href'))) { return; }
		var f = formulaireDeconnexion();
		if (!f) {
			// pas de formulaire dans la page : on en construit un avec le jeton présent ailleurs dans la page
			var jeton = document.querySelector('input[name="csrfToken"]');
			if (!jeton) { return; } // rien pour signer la requête : on laisse le lien (le serveur refusera)
			f = document.createElement('form');
			f.method = 'post';
			f.action = lien.getAttribute('href');
			f.style.display = 'none';
			var champ = document.createElement('input');
			champ.type = 'hidden'; champ.name = 'csrfToken'; champ.value = jeton.value;
			f.appendChild(champ);
			document.body.appendChild(f);
		}
		e.preventDefault();
		f.submit();
	}, true);
})();
