<?php

$set_id = $this->getVar("set_id");
$allLocationsIds = $this->getVar("allLocationsIds");
?>
<h1> Traitement par lot des trombones </h1>

<form method="POST" action="/gestion/index.php/BatchInterstitial/BatchInterstitial/Batch">
    <input type="hidden" name="set_id" value="<?= $set_id ?>">
    <input type="hidden" name="location_id" value="">

    <h2>1. Choisir l'emplacement concerné</h2>
    <div class="emplacementsLists">
        <?php
        foreach ($allLocationsIds as $locationId) {
            $vt_location = new ca_storage_locations($locationId);
            $locationName = $vt_location->getWithTemplate("^ca_storage_locations.hierarchy.preferred_labels%delimiter=_➔_&hierarchyDirection=asc&maxLevelsFromBottom=4");
            $locationId = $vt_location->get("location_id");
        ?>
            <div class="labelInfo roundedRel caRelatedItem" data-locationId='<?= $locationId ?>'>
                <a class="caEditItemButton"> <?= $locationName ?></a>

            </div>

        <?php
        } ?>
    </div>
    <h2 style="clear:both">2. Choisir le type de traitement</h2>

    <span id="Screen102_402_bundle">
        <div class="bundleLabel"><span class="formLabelText" id="">Statut de la localisation</span>
            <div class="editorBatchModeControl">Par lot <select name="statut_loc_batch_mode" id="statut_loc_batch_mode" onchange="hideShowContenu('contenu_statut_loc','statut_loc_batch_mode');return false;" id="">
                    <option value="_disabled_">ne pas utiliser</option>
                    <option value="_add_">ajouter à chaque élément</option>
                    <option value="_replace_">valeurs de remplacement</option>
                    <option value="_delete_">retirer toutes les valeurs</option>
                </select>
            </div>


            <div class="bundleContainer">
                <div class="caItemList">
                    <div id="contenu_statut_loc" class="labelInfo" style="background-color: rgb(255, 255, 255);display:none">
                        <table class="attributeListItem">
                            <tbody>
                                <tr>
                                    <td class="attributeListItem">
                                        <div class="formLabel">
                                            <div style="column-count: 6;">
                                                <input name="statut_loc" value="" id="" checked="1" type="radio">
                                                -<br>
                                                <input name="statut_loc" value="953" id="" type="radio">
                                                &nbsp;&nbsp;&nbsp; Actuelle<br>
                                                <input name="statut_loc" value="954" id="" type="radio">
                                                &nbsp;&nbsp;&nbsp; Terminée<br>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>

    </span>

    <span id="Screen102_391_bundle">
        <div class="bundleLabel"><span class="formLabelText" id="ca_attribute_InterstitialEditorFormP416ObjectEditorForm_44684_depositaire">Dépositaire</span>
            <div class="editorBatchModeControl">Par lot <select name="depositaire_batch_mode" id="depositaire_batch_mode" onchange="hideShowContenu('contenu_depositaire', 'depositaire_batch_mode');return false;" id="">
                    <option value="_disabled_">ne pas utiliser</option>
                    <option value="_add_">ajouter à chaque élément</option>
                    <option value="_replace_">valeurs de remplacement</option>
                    <option value="_delete_">retirer toutes les valeurs</option>
                </select>
            </div>

            <div id="" style="">


                <div class="bundleContainer">
                    <div class="caItemList">
                        <div id="contenu_depositaire" class="labelInfo repeatingItem" style="display:none">
                            <table class="attributeListItem">
                                <tbody>
                                    <tr>
                                        <td class="attributeListItem">
                                            <div class="formLabel"><span class="_attribute_value_depositaire_txt">Dépositaire</span><br><input name="depositaire_texte" height="1" value="" maxlength="65535" class="ui-autocomplete-input" id="" rows="1" style="width: 240px;" size="" type="text" autocomplete="off">

                                            </div>
                                        </td>
                                        <td class="attributeListItem">
                                            <div class="formLabel"><span class="_attribute_value_fonction_txt">Fonction</span><br><input name="depositaire_fonction" height="1" value="" maxlength="65535" class="" id="" rows="1" style="width: 240px;" size="" type="text">
                                            </div>
                                        </td>
                                        <td class="attributeListItem">
                                            <div class="formLabel"><span class="_attribute_value_Ancien_depositaire">Ancien dépositaire</span><br><input name="depositaire_ancien" class="" value="982" type="hidden">
                                                <input name="depositaire_ancien" class="" id="" value="969" type="checkbox">
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </span>

    <span id="Screen102_410_bundle">
        <div class="bundleLabel"><span class="formLabelText" id="ca_attribute_InterstitialEditorFormP416ObjectEditorForm_44684_recolement">Inspection</span> 
        <div class="editorBatchModeControl">Par lot <select name="inspection_batch_mode" id="inspection_batch_mode" onchange="hideShowContenu('inspection_contenu', 'inspection_batch_mode');return false;" id="">
                    <option value="_disabled_">ne pas utiliser</option>
                    <option value="_add_">ajouter à chaque élément</option>
                    <option value="_replace_">valeurs de remplacement</option>
                    <option value="_delete_">retirer toutes les valeurs</option>
                </select>
            </div>
            <div id="P410InterstitialEditorFormP416ObjectEditorForm_44684_attribute_226" style="">
                

                <div class="bundleContainer">
                    <div class="caItemList">
                        <div id="inspection_contenu" class="labelInfo repeatingItem" style="background-color: rgb(255, 255, 255);display:none">
                            
                            <table class="attributeListItem">
                                <tbody>
                                    <tr>
                                        <td class="attributeListItem">
                                            <div class="formLabel"><span class="_attribute_value_raison_recolement">Raison</span><br>
                                                <div style="column-count: 4;">
                                                    <input name="inspection_raison" value="" id="" checked="1" type="radio">
                                                    Indéfini<br>
                                                    <input name="inspection_raison" value="957" id="" type="radio">
                                                    &nbsp;&nbsp;&nbsp; Récolement<br>
                                                    <input name="inspection_raison" value="958" id="" type="radio">
                                                    &nbsp;&nbsp;&nbsp; Suivi annuel<br>
                                                    <input name="inspection_raison" value="956" id="" type="radio">
                                                    &nbsp;&nbsp;&nbsp; État annuel<br>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            <table class="attributeListItem">
                                <tbody>
                                    <tr>
                                        <td class="attributeListItem">
                                            <div class="formLabel"><span class="_attribute_value_date_recolement_txt">Date</span><br><input name="inspection_date" id="" size="" value="" maxlength="255" class="dateBg" rows="1" style="" type="text">
                                            </div>
                                        </td>
                                        <td class="attributeListItem"></td>
                                    </tr>
                                </tbody>
                            </table>
                            <table class="attributeListItem">
                                <tbody>
                                    <tr>
                                        <td class="attributeListItem">
                                            <div class="formLabel"><span class="_attribute_value_recol_liste">Récolement</span><br>
                                                <div style="column-count: 4;">
                                                    <input name="inspection_recolement" value="" id="" checked="1" type="radio">
                                                    -<br>
                                                    <input name="inspection_recolement" value="844" id="" type="radio">
                                                    &nbsp;&nbsp;&nbsp; Non vu<br>
                                                    <input name="inspection_recolement" value="845" id="" type="radio">
                                                    &nbsp;&nbsp;&nbsp; Vu<br>
                                                    <input name="inspection_recolement" value="846" id="" type="radio">
                                                    &nbsp;&nbsp;&nbsp; Non récolé<br>
                                                    <input name="inspection_recolement" value="847" id="" type="radio">
                                                    &nbsp;&nbsp;&nbsp; Retour temporaire<br>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            <table class="attributeListItem">
                                <tbody>
                                    <tr>
                                        <td class="attributeListItem">
                                            <div class="formLabel"><span class="_attribute_value_commentaire_recol">Commentaire sur l’état du bien</span><br><textarea name="inspection_commentaire" wrap="soft" maxlength="65535" class="" id="" style="width: 660px; height: 48px;"></textarea>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </span>
    <button type="submit">Valider</button>
</form>

<script>
    function hideShowContenu(id, selectId) {
        console.log("value", $('#' + selectId).val());
        if ($('#' + selectId).val() != "_disabled_" && $('#' + selectId).val() != "_delete_"){
            $('#' + id).slideDown();
        }else{
            $('#' + id).slideUp();
        }
     
    }

    $(document).ready(function(){
        $('.caRelatedItem').click(function(){
            if ($(this).hasClass('selected')){
                $(this).removeClass('selected');
            }else{
                $(this).addClass('selected');
            }
            let AllLocSelectedIds = [];
            let AllLocSelected = $('.caRelatedItem.selected').each(function(){
                AllLocSelectedIds.push($(this).data('locationid'));
            });
            $('input[name="location_id"]').val(AllLocSelectedIds.join(","));
        })
    })
</script>

<style>
    .caRelatedItem.selected{
        background-color: #1fabae;
    }
    .caRelatedItem.selected a{
        color: white;
    }
</style>