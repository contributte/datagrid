import { Datagrid } from "../..";
import { DatagridPlugin } from "../../types";

export class ItemDetailPlugin implements DatagridPlugin {
	onDatagridInit(datagrid: Datagrid): boolean {
		datagrid.ajax.addEventListener("interact", (e) => {
			const el = e.detail.element;
			if (!el.hasAttribute("data-toggle-detail")) return;
			if (el.getAttribute("data-toggle-detail-grid-fullname") !== datagrid.name) return;

			const contentRow = datagrid.el.querySelector<HTMLElement>(
				`.${CSS.escape(`item-detail-${datagrid.name}-id-${el.getAttribute("data-toggle-detail")}`)}`
			);
			if (!contentRow) return;

			contentRow.classList.add("datagrid--content-row");
			contentRow.classList.toggle("is-active");

			// Once loaded, the detail is only toggled locally instead of being fetched again
			if (contentRow.childElementCount > 0) {
				e.preventDefault();
			}
		});

		datagrid.ajax.addEventListener("success", ({detail: {payload}}) => {
			if (payload._datagrid_redrawItem_id && payload._datagrid_redrawItem_class) {
				datagrid.el.querySelector<HTMLTableRowElement>(
					`tr[data-id='${payload._datagrid_redrawItem_id}']`
				)?.setAttribute("class", payload._datagrid_redrawItem_class)
			}
		})

		return true;
	}
}
