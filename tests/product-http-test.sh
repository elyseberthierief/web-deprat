#!/usr/bin/env bash
set -eu
wp="php /tmp/wp-cli.phar"
wp_path="/tmp/deprat-wp"
base="http://127.0.0.1:8099"
# Fixture de test : imposer le thème classique attendu et ouvrir le catalogue.
# WooCommerce récent peut activer le mode « bientôt disponible » à l’installation.
if [ "$($wp option get stylesheet --path="$wp_path")" != "astra" ]; then
    $wp theme install astra --version=4.14.3 --force --activate --path="$wp_path"
fi
test "$($wp option get stylesheet --path="$wp_path")" = "astra"
$wp option update woocommerce_coming_soon no --path="$wp_path"
$wp option update woocommerce_store_pages_only no --path="$wp_path"

product_id="$($wp post list --post_type=product --name=tube-de-test --field=ID --path="$wp_path")"
piece_id="$($wp post list --post_type=product --name=embout-deprat-de-test --field=ID --path="$wp_path")"
test -n "$product_id"
test -n "$piece_id"

php -S 127.0.0.1:8099 -t "$wp_path" >/tmp/deprat-wp-server.log 2>&1 &
server_pid=$!
trap 'kill "$server_pid" 2>/dev/null || true' EXIT
curl -fsS --retry 12 --retry-delay 1 --retry-connrefused "$base/?post_type=product&p=$product_id" -o /tmp/deprat-product.html
for expected in "deprat-product-breadcrumb" "Vue 3D" "Réf. :" "Informations techniques" "Acier galvanisé" "NF EN 12194" "Couple de destruction" "192 pièces" "Schéma dimensionnel personnalisé" "Notice complémentaire" "Documents &amp; schémas" "product-technical-front.css"; do
    grep -Fq "$expected" /tmp/deprat-product.html || { echo "Boutique : élément manquant : $expected" >&2; exit 1; }
done
echo "La page produit Astra contient les informations techniques."
curl -fsS "$base/wp-content/uploads/integration-test/fiche.pdf" -o /tmp/deprat-test.pdf
test "$(head -c 4 /tmp/deprat-test.pdf)" = "%PDF" || { echo "Le PDF téléchargé ne correspond pas au fichier attendu." >&2; exit 1; }
echo "Le PDF est téléchargeable."

# Refuser les téléchargements des devis et factures depuis une session anonyme.
private_status="$(curl -sS -o /tmp/deprat-private-denied.html -w '%{http_code}' \
    "$base/?deprat_document=1&order_id=1&type=devis&_wpnonce=invalid")"
if [ "$private_status" != 403 ]; then
    echo "SÉCURITÉ : PDF privé anonyme non refusé (HTTP $private_status)." >&2
    exit 1
fi
echo "L’accès anonyme aux documents privés est refusé (403)."

status="$(curl -sS -b 'wordpress_test_cookie=WP%20Cookie%20check' -c /tmp/deprat-cookies -o /tmp/deprat-login.html -w '%{http_code}' \
    --data-urlencode 'log=deprat-test' --data-urlencode 'pwd=deprat-test' --data-urlencode 'wp-submit=Log In' \
    --data-urlencode "redirect_to=$base/wp-admin/" --data-urlencode 'testcookie=1' "$base/wp-login.php")"
if [ "$status" != 302 ]; then
    echo "Connexion au compte de test : réponse HTTP $status." >&2
    grep -E 'login_error|message|Erreur|error' /tmp/deprat-login.html | head -5 >&2 || true
    exit 1
fi
# L’assistant de première installation ne concerne pas un site déjà configuré.
$wp transient delete _wc_activation_redirect --path="$wp_path" >/dev/null 2>&1 || true
admin_status="$(curl -sS -b /tmp/deprat-cookies -D /tmp/deprat-admin-headers -o /tmp/deprat-admin.html -w '%{http_code}' "$base/wp-admin/post.php?post=$product_id&action=edit")"
if [ "$admin_status" != 200 ]; then
    echo "Page d’administration : réponse HTTP $admin_status." >&2
    grep -i '^location:' /tmp/deprat-admin-headers >&2 || true
    exit 1
fi
for expected in "Fiche technique DEPRAT" "Acier galvanisé" "Mode de calcul" "Fiches techniques PDF" "Visualisation 3D" "product-technical-admin.js" "product-technical-admin.css"; do
    grep -Fq "$expected" /tmp/deprat-admin.html || { echo "Administration : élément manquant : $expected" >&2; exit 1; }
done
echo "Pages Astra de la boutique et de l’administration, et téléchargement du PDF vérifiés."
# La visionneuse doit être réservée aux administrateurs et accessible dans le menu.
glb_status="$(curl -sS -b /tmp/deprat-cookies -o /tmp/deprat-glb-admin.html -w '%{http_code}' "$base/wp-admin/admin.php?page=deprat-glb-manager")"
test "$glb_status" = 200
for expected in "Gestion GLB" "dglb-viewer" "dglb-file" "Bibliothèque GLB" "model-viewer.min.js"; do
    grep -Fq "$expected" /tmp/deprat-glb-admin.html || { echo "Gestion GLB : élément manquant : $expected" >&2; exit 1; }
done
glb_guest="$(curl -sS -o /dev/null -w '%{http_code}' "$base/wp-admin/admin.php?page=deprat-glb-manager")"
case "$glb_guest" in 302|403) ;; *) echo "Gestion GLB accessible sans connexion (HTTP $glb_guest)" >&2; exit 1;; esac
echo "Gestion GLB : page administrateur et protection de la session vérifiées."
node "$GITHUB_WORKSPACE/tests/product-admin-real-browser.js" "$product_id" "$piece_id"

node "$GITHUB_WORKSPACE/tests/product-list-admin-real-browser.js" "$product_id" "$piece_id"
