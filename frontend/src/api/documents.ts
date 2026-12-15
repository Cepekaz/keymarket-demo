/**
 * Every GraphQL request the frontend makes, in one place.
 *
 * `npm run codegen` reads these strings together with the backend schema and
 * generates exact TypeScript types for their variables and results (src/gql/).
 */
import { graphql } from '../gql';

export const ProductCardFields = graphql(`
  fragment ProductCardFields on Product {
    id
    slug
    name
    title
    type
    coverUrl
    platform {
      code
      name
      device
    }
    region {
      code
      name
    }
    retailPrice {
      cents
      currency
    }
    lowestPrice {
      cents
      currency
    }
    discountPercent
    offerCount
    inStock
  }
`);

export const HomepageQuery = graphql(`
  query Homepage {
    homepage {
      __typename
      ... on BannerCarouselBlock {
        id
        banners {
          id
          title
          subtitle
          imageUrl
          ctaLabel
          linkUrl
        }
      }
      ... on CategoryGridBlock {
        id
        title
        categories {
          id
          name
          icon
          linkUrl
        }
      }
      ... on ProductRailBlock {
        id
        title
        subtitle
        viewAllUrl
        products {
          ...ProductCardFields
        }
      }
    }
  }
`);

export const StoreQuery = graphql(`
  query Store($filter: ProductFilter, $sort: ProductSort, $page: Int, $pageSize: Int) {
    products(filter: $filter, sort: $sort, page: $page, pageSize: $pageSize) {
      items {
        ...ProductCardFields
      }
      total
      page
      pageSize
      totalPages
      didYouMean
      facets {
        platforms {
          value
          label
          count
        }
        regions {
          value
          label
          count
        }
        types {
          value
          label
          count
        }
        priceRange {
          min
          max
        }
      }
    }
  }
`);

export const SearchSuggestionsQuery = graphql(`
  query SearchSuggestions($query: String!, $limit: Int) {
    searchSuggestions(query: $query, limit: $limit) {
      total
      didYouMean
      products {
        id
        slug
        title
        coverUrl
        lowestPrice {
          cents
          currency
        }
        discountPercent
      }
    }
  }
`);

export const ProductQuery = graphql(`
  query Product($slug: String!) {
    product(slug: $slug) {
      ...ProductCardFields
      heroUrl
      screenshots
      description
      developer
      publisher
      releaseDate
      genres
      metacritic
      platform {
        code
        name
        device
        activation
      }
      region {
        code
        name
        description
      }
      offers {
        id
        stock
        discountPercent
        price {
          cents
          currency
        }
        seller {
          id
          name
          rating
          reviewsCount
          verified
        }
      }
      otherVersions {
        ...ProductCardFields
      }
    }
  }
`);

export const CartQuery = graphql(`
  query Cart($items: [CartItemInput!]!) {
    cart(items: $items) {
      itemCount
      hasProblems
      total {
        cents
        currency
      }
      lines {
        offerId
        quantity
        available
        problem
        lineTotal {
          cents
          currency
        }
        offer {
          id
          price {
            cents
            currency
          }
          seller {
            id
            name
            rating
          }
          product {
            id
            slug
            title
            coverUrl
            retailPrice {
              cents
              currency
            }
          }
        }
      }
    }
  }
`);

export const UserFields = graphql(`
  fragment UserFields on User {
    id
    email
    displayName
    createdAt
  }
`);

export const MeQuery = graphql(`
  query Me {
    me {
      ...UserFields
    }
  }
`);

export const LoginMutation = graphql(`
  mutation Login($input: LoginInput!) {
    login(input: $input) {
      token
      user {
        ...UserFields
      }
    }
  }
`);

export const RegisterMutation = graphql(`
  mutation Register($input: RegisterInput!) {
    register(input: $input) {
      token
      user {
        ...UserFields
      }
    }
  }
`);

export const OrderFields = graphql(`
  fragment OrderFields on Order {
    id
    status
    createdAt
    expiresAt
    paidAt
    total {
      cents
      currency
    }
    items {
      id
      productTitle
      productSlug
      coverUrl
      sellerName
      quantity
      keys
      unitPrice {
        cents
        currency
      }
    }
    payments {
      id
      status
      cardBrand
      cardLast4
      failureMessage
      createdAt
      amount {
        cents
        currency
      }
    }
  }
`);

export const CheckoutMutation = graphql(`
  mutation Checkout($input: CheckoutInput!) {
    checkout(input: $input) {
      ...OrderFields
    }
  }
`);

export const OrderQuery = graphql(`
  query Order($id: ID!) {
    order(id: $id) {
      ...OrderFields
    }
  }
`);

export const MyOrdersQuery = graphql(`
  query MyOrders {
    myOrders {
      ...OrderFields
    }
  }
`);

export const PayOrderMutation = graphql(`
  mutation PayOrder($input: PayOrderInput!) {
    payOrder(input: $input) {
      success
      errorMessage
      order {
        ...OrderFields
      }
    }
  }
`);
