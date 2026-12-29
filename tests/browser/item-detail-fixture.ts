import naja from "naja";
import {NajaAjax} from "../../assets/ajax/naja";
import {ItemDetailPlugin} from "../../assets/plugins/features/item-detail";

const ajax = new NajaAjax(naja);
ajax.onInit();
naja.initialize();
const plugin = new ItemDetailPlugin();
const el = document.querySelector<HTMLElement>("[data-datagrid-name]")!;
plugin.onDatagridInit({el, name: el.getAttribute("data-datagrid-name")!, ajax} as any);
Object.assign(window, {naja, ajax, plugin});
