import { createBrowserRouter, Navigate } from 'react-router-dom'
import { LoginPage } from '../pages/LoginPage'
import { RegisterPage } from '../pages/RegisterPage'
import { AuditLogsPage } from '../pages/AuditLogsPage'
import { CategoriesPage } from '../pages/CategoriesPage'
import { CustomerPricingPage } from '../pages/CustomerPricingPage'
import { CustomersPage } from '../pages/CustomersPage'
import { DashboardPage } from '../pages/DashboardPage'
import { DistributionPage } from '../pages/DistributionPage'
import { ExpensesPage } from '../pages/ExpensesPage'
import { FinancePage } from '../pages/FinancePage'
import { InventoryPage } from '../pages/InventoryPage'
import { NotificationsPage } from '../pages/NotificationsPage'
import { PaymentsPage } from '../pages/PaymentsPage'
import { ReceiptsPage } from '../pages/ReceiptsPage'
import { ProductsPage } from '../pages/ProductsPage'
import { PurchaseReturnsPage } from '../pages/PurchaseReturnsPage'
import { PurchasesPage } from '../pages/PurchasesPage'
import { QuotationsPage } from '../pages/QuotationsPage'
import { CustomProductRequestsPage } from '../pages/CustomProductRequestsPage'
import { EmployeeAdvancesPage } from '../pages/EmployeeAdvancesPage'
import { SalaryPaymentsPage } from '../pages/SalaryPaymentsPage'
import { ReportsPage } from '../pages/ReportsPage'
import { CommissionsPage } from '../pages/CommissionsPage'
import { RolesPage } from '../pages/RolesPage'
import { SalesInvoicesPage } from '../pages/SalesInvoicesPage'
import { SalesOrdersPage } from '../pages/SalesOrdersPage'
import { SalesReturnsPage } from '../pages/SalesReturnsPage'
import { SettingsPage } from '../pages/SettingsPage'
import { StockCountsPage } from '../pages/StockCountsPage'
import { SupplierPaymentsPage } from '../pages/SupplierPaymentsPage'
import { SuppliersPage } from '../pages/SuppliersPage'
import { SystemStatusPage } from '../pages/SystemStatusPage'
import { UsersPage } from '../pages/UsersPage'
import { WarehousesPage } from '../pages/WarehousesPage'
import { NotFoundPage } from '../pages/NotFoundPage'
import { ProtectedRoute } from '../components/shared/ProtectedRoute'
import { PublicRoute } from '../components/shared/PublicRoute'

export const router = createBrowserRouter([
  {
    path: '/',
    element: (
      <ProtectedRoute>
        <DashboardPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/quotations',
    element: (
      <ProtectedRoute permission="sales.view">
        <QuotationsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/custom-product-requests',
    element: (
      <ProtectedRoute permission="sales.view">
        <CustomProductRequestsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/employee-advances',
    element: (
      <ProtectedRoute permission="employees.manage">
        <EmployeeAdvancesPage />
      </ProtectedRoute>
    ),
  },

  {
    path: '/salary-payments',
    element: (
      <ProtectedRoute permission="employees.manage">
        <SalaryPaymentsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/sales-orders',
    element: (
      <ProtectedRoute permission="sales.view">
        <SalesOrdersPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/sales-invoices',
    element: (
      <ProtectedRoute permission="sales.view">
        <SalesInvoicesPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/sales-returns',
    element: (
      <ProtectedRoute permission="sales.view">
        <SalesReturnsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/payments',
    element: (
      <ProtectedRoute permission="payments.view">
        <PaymentsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/receipts',
    element: (
      <ProtectedRoute permission="payments.view">
        <ReceiptsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/customer-pricing',
    element: (
      <ProtectedRoute permission="customers.view">
        <CustomerPricingPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/products',
    element: (
      <ProtectedRoute permission="products.view">
        <ProductsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/categories',
    element: (
      <ProtectedRoute permission="products.view">
        <CategoriesPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/suppliers',
    element: (
      <ProtectedRoute permission="suppliers.view">
        <SuppliersPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/customers',
    element: (
      <ProtectedRoute permission="customers.view">
        <CustomersPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/warehouses',
    element: (
      <ProtectedRoute permission="warehouses.view">
        <WarehousesPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/purchases',
    element: (
      <ProtectedRoute permission="purchases.view">
        <PurchasesPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/purchase-returns',
    element: (
      <ProtectedRoute permission="purchases.view">
        <PurchaseReturnsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/supplier-payments',
    element: (
      <ProtectedRoute permission="payments.view">
        <SupplierPaymentsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/expenses',
    element: (
      <ProtectedRoute permission="expenses.view">
        <ExpensesPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/finance',
    element: (
      <ProtectedRoute permission="accounting.view">
        <FinancePage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/distribution',
    element: (
      <ProtectedRoute permission="trips.create">
        <DistributionPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/settings',
    element: (
      <ProtectedRoute permission="settings.view">
        <SettingsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/inventory',
    element: (
      <ProtectedRoute permission="inventory.view">
        <InventoryPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/stock-counts',
    element: (
      <ProtectedRoute permission="inventory.view">
        <StockCountsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/commissions',
    element: (
      <ProtectedRoute permission="reports.view">
        <CommissionsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/reports',
    element: (
      <ProtectedRoute permission="reports.view">
        <ReportsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/notifications',
    element: (
      <ProtectedRoute>
        <NotificationsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/system',
    element: (
      <ProtectedRoute>
        <SystemStatusPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/users',
    element: (
      <ProtectedRoute permission="users.view">
        <UsersPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/roles',
    element: (
      <ProtectedRoute permission="roles.view">
        <RolesPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/audit-logs',
    element: (
      <ProtectedRoute permission="audit.view">
        <AuditLogsPage />
      </ProtectedRoute>
    ),
  },
  {
    path: '/dashboard',
    element: <Navigate to="/" replace />,
  },
  {
    path: '/login',
    element: (
      <PublicRoute>
        <LoginPage />
      </PublicRoute>
    ),
  },
  {
    path: '/register',
    element: (
      <PublicRoute>
        <RegisterPage />
      </PublicRoute>
    ),
  },
  {
    path: '*',
    element: <NotFoundPage />,
  },
])
