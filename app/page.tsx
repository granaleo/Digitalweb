import Image from 'next/image'
import Link from 'next/link'

export default function Home() {
  return (
    <div className="min-h-screen">
      {/* Hero Section */}
      <section className="bg-gradient-to-r from-primary to-secondary text-white py-20">
        <div className="container mx-auto px-4">
          <div className="max-w-3xl mx-auto text-center">
            <h1 className="text-5xl font-bold mb-6">
              Soluciones Web a Medida para tu Negocio
            </h1>
            <p className="text-xl mb-8">
              Desarrollamos sistemas web personalizados, páginas web profesionales y soluciones digitales que impulsan tu negocio.
            </p>
            <Link 
              href="/contacto" 
              className="bg-white text-primary px-8 py-3 rounded-full font-semibold hover:bg-gray-100 transition-colors"
            >
              Comienza tu Proyecto
            </Link>
          </div>
        </div>
      </section>

      {/* Servicios Section */}
      <section className="py-20">
        <div className="container mx-auto px-4">
          <h2 className="text-3xl font-bold text-center mb-12">Nuestros Servicios</h2>
          <div className="grid grid-cols-1 md:grid-cols-3 gap-8">
            {/* Sistema de Reservas */}
            <div className="bg-white p-6 rounded-lg shadow-lg">
              <h3 className="text-xl font-semibold mb-4">Sistema de Reservas</h3>
              <p className="text-gray-600">
                Gestiona turnos, citas y reservas de manera eficiente con nuestro sistema personalizado.
              </p>
            </div>

            {/* E-commerce */}
            <div className="bg-white p-6 rounded-lg shadow-lg">
              <h3 className="text-xl font-semibold mb-4">E-commerce</h3>
              <p className="text-gray-600">
                Tiendas online con carrito de compras, gestión de inventario y pasarelas de pago.
              </p>
            </div>

            {/* Sistemas Deportivos */}
            <div className="bg-white p-6 rounded-lg shadow-lg">
              <h3 className="text-xl font-semibold mb-4">Sistemas Deportivos</h3>
              <p className="text-gray-600">
                Gestión de ligas, tablas de posiciones y fichajes para clubes deportivos.
              </p>
            </div>
          </div>
        </div>
      </section>

      {/* CTA Section */}
      <section className="bg-gray-100 py-20">
        <div className="container mx-auto px-4 text-center">
          <h2 className="text-3xl font-bold mb-6">¿Listo para transformar tu negocio?</h2>
          <p className="text-xl text-gray-600 mb-8">
            Contáctanos hoy mismo y descubre cómo podemos ayudarte a alcanzar tus objetivos.
          </p>
          <Link 
            href="/contacto" 
            className="bg-primary text-white px-8 py-3 rounded-full font-semibold hover:bg-secondary transition-colors"
          >
            Contáctanos
          </Link>
        </div>
      </section>
    </div>
  )
} 