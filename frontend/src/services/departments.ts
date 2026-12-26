import { requestData } from "@/lib/api"
import type { Department } from "@/types/api"

export interface DepartmentPayload {
  name: string
  code: string
  parent_id?: number | null
  leader_user_id?: number | null
  sort?: number
  status: "active" | "disabled"
}

export async function fetchDepartments(): Promise<Department[]> {
  return requestData<Department[]>("/departments")
}

export async function createDepartment(payload: DepartmentPayload): Promise<Department> {
  return requestData<Department>("/departments", { method: "POST", body: payload })
}

export async function updateDepartment(id: number, payload: DepartmentPayload): Promise<Department> {
  return requestData<Department>(`/departments/${id}`, { method: "PUT", body: payload })
}

/** 将部门树扁平化为带层级的列表（用于下拉选择与表格展示） */
export function flattenDepartments(
  tree: Department[],
  depth = 0
): { department: Department; depth: number }[] {
  const result: { department: Department; depth: number }[] = []
  tree.forEach((department) => {
    result.push({ department, depth })
    if (department.children?.length) {
      result.push(...flattenDepartments(department.children, depth + 1))
    }
  })
  return result
}
