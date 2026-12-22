<?php

class BatchInterstitialController extends ActionController
{
    # -------------------------------------------------------
    /**
     *
     */
    protected $opo_config;        // plugin configuration file

    public function __construct(&$po_request, &$po_response, $pa_view_paths = null)
    {
        parent::__construct($po_request, $po_response, $pa_view_paths);

        if (!$this->request->user->canDoAction('can_use_recolementsmf_plugin')) {
            $this->response->setRedirect($this->request->config->get('error_display_url') . '/n/2320?r=' . urlencode($this->request->getFullUrlPath()));
            return;
        }

        $ps_plugin_path = __CA_BASE_DIR__ . "/app/plugins/BatchInterstitial";

        if (file_exists($ps_plugin_path . '/conf/local/batchinterstitial.conf')) {
            $this->opo_config = Configuration::load($ps_plugin_path . '/conf/local/batchinterstitial.conf');
        } else {
            $this->opo_config = Configuration::load($ps_plugin_path . '/conf/batchinterstitial.conf');
        }
    }

    public function Index()
    {
        $set_id = $this->request->getParameter("set_id", pInteger);


        $vt_set = new ca_sets($set_id);

        $setItems = explode(";", $vt_set->getWithTemplate("^ca_set_items.item_id"));

        $setItems = array_filter($setItems);
        $allLocationsIds = "";
        foreach ($setItems as $setItem) {
            $vt_set_item = new ca_set_items($setItem);
            $vt_obj = new ca_objects($vt_set_item->get("row_id"));
            $allLocationsIds .= $vt_obj->getWithTemplate("<unit relativeTo='ca_storage_locations'delimiter=';'>^ca_storage_locations.location_id</unit>") . ";";
        }
        $allLocationsIds = array_filter(explode(";", $allLocationsIds));
        $allLocationsIds = array_unique($allLocationsIds);


        $this->view->setVar('set_id', $set_id);
        $this->view->setVar('allLocationsIds', $allLocationsIds);
        $this->render('batch_interstitial_index_html.php');
    }

    public function Batch()
    {

        $o_data = new Db();
        $set_id = $this->request->getParameter("set_id", pInteger);
        $locations_id = $this->request->getParameter("location_id", pString);
        if (!$locations_id) {

            $this->notification->addNotification("Veuillez choisir au moins un emplacement", __NOTIFICATION_TYPE_ERROR__);
            $this->redirect("/gestion/index.php/BatchInterstitial/BatchInterstitial/Index/set_id/$set_id");
            return false;
        }
        $statut_loc_batch_mode = $this->request->getParameter("statut_loc_batch_mode", pString);
        $depositaire_batch_mode = $this->request->getParameter("depositaire_batch_mode", pString);
        $inspection_batch_mode = $this->request->getParameter("inspection_batch_mode", pString);
        $locations_id = explode(",", $locations_id);
        foreach ($locations_id as $location_id) {
            //ON RECUPERE TOUTES LES RELATIONS LIES A LOBJETS ET LES ITEMS DU SET
            $query = "SELECT relation_id, object_id
        FROM ca_set_items
        LEFT JOIN ca_objects_x_storage_locations on ca_set_items.row_id = ca_objects_x_storage_locations.object_id
        where set_id = $set_id and location_id = $location_id";

            $qr_result = $o_data->query($query);
            $i = 1;
            while ($qr_result->nextRow()) {

                $vt_relation = new ca_objects_x_storage_locations($qr_result->get("relation_id"));
                $vt_relation->setMode(ACCESS_WRITE);
                $i++;

                switch ($statut_loc_batch_mode) {
                    case "_add_":
                        $statut_loc = $this->request->getParameter("statut_loc", pString);
                        $vt_relation->addAttribute(["Statut_de_la_localisation" => $statut_loc], "Statut_de_la_localisation");
                        $vt_relation->update();

                        break;
                    case "_replace_":
                        $statut_loc = $this->request->getParameter("statut_loc", pString);
                        $vt_relation->removeAttributes("Statut_de_la_localisation");
                        $vt_relation->update();
                        $vt_relation->addAttribute(["Statut_de_la_localisation" => $statut_loc], "Statut_de_la_localisation");
                        $vt_relation->update();
                        break;
                    case "_delete_":
                        $statut_loc_batch_mode = "delete";
                        $vt_relation->removeAttributes("Statut_de_la_localisation");
                        $vt_relation->update();
                        break;
                    default:
                        break;
                }

                switch ($depositaire_batch_mode) {
                    case "_add_":
                        $depositaire_texte = $this->request->getParameter("depositaire_texte", pString);
                        $depositaire_fonction = $this->request->getParameter("depositaire_fonction", pString);
                        $depositaire_ancien = $this->request->getParameter("depositaire_ancien", pString);
                        $depositaire = ["depositaire_txt" => $depositaire_texte, "fonction_txt" => $depositaire_fonction, "Ancien_depositaire" => $depositaire_ancien];

                        $vt_relation->addAttribute($depositaire, "depositaire");
                        $vt_relation->update();

                        break;
                    case "_replace_":
                        $depositaire_texte = $this->request->getParameter("depositaire_texte", pString);
                        $depositaire_fonction = $this->request->getParameter("depositaire_fonction", pString);
                        $depositaire_ancien = $this->request->getParameter("depositaire_ancien", pString);
                        $depositaire = ["depositaire_txt" => $depositaire_texte, "fonction_txt" => $depositaire_fonction, "Ancien_depositaire" => $depositaire_ancien];

                        $vt_relation->removeAttributes("depositaire");
                        $vt_relation->update();
                        $vt_relation->addAttribute($depositaire, "depositaire");
                        $vt_relation->update();
                        break;
                    case "_delete_":
                        $vt_relation->removeAttributes("depositaire");
                        $vt_relation->update();
                        break;
                    default:
                        break;
                }

                switch ($inspection_batch_mode) {
                    case "_add_":
                        $inspection_raison = $this->request->getParameter("inspection_raison", pString);
                        $inspection_date = $this->request->getParameter("inspection_date", pString);
                        $inspection_recolement = $this->request->getParameter("inspection_recolement", pString);
                        $inspection_commentaire = $this->request->getParameter("inspection_commentaire", pString);

                        $recolement = ["raison_recolement" => $inspection_recolement, "date_recolement_txt" => $inspection_date, "commentaire_recol" => $inspection_commentaire, "recol_liste" => $inspection_recolement];
                        $vt_relation->addAttribute($recolement, "recolement");
                        $vt_relation->update();
                        break;
                    case "_replace_":
                        $inspection_raison = $this->request->getParameter("inspection_raison", pString);
                        $inspection_date = $this->request->getParameter("inspection_date", pString);
                        $inspection_recolement = $this->request->getParameter("inspection_recolement", pString);
                        $inspection_commentaire = $this->request->getParameter("inspection_commentaire", pString);

                        $recolement = ["raison_recolement" => $inspection_raison, "date_recolement_txt" => $inspection_date, "commentaire_recol" => $inspection_commentaire, "recol_liste" => $inspection_recolement];


                        $vt_relation->removeAttributes("recolement");
                        $vt_relation->update();
                        $vt_relation->addAttribute($recolement, "recolement");
                        $vt_relation->update();
                        break;
                    case "_delete_":
                        $vt_relation->removeAttributes("recolement");
                        $vt_relation->update();
                        break;
                    default:
                        break;
                }
            }
        }

        $this->view->setVar('set_id', $set_id);
        $this->view->setVar('location_id', $location_id);
        $this->view->setVar('nb_objets', $i);

        $this->render("batch_end_html.php");

        //

    }
}
